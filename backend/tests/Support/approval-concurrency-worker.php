<?php

declare(strict_types=1);

use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyState;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Approval\UncertainExecution;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Security\SessionAdministrationIntent;
use App\Application\Security\SessionAdministrationOperation;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = getenv('GF04C_ACTION') ?: '';
$operationIdentity = getenv('GF04C_OPERATION') ?: '';
$requestId = getenv('GF04C_REQUEST_ID') ?: '';
$barrier = getenv('GF04C_BARRIER_DIR') ?: '';
$appName = getenv('GF04C_APP_NAME') ?: '';
if (! in_array($action, ['direct', 'execute', 'withdraw', 'invalidate', 'expire', 'policy', 'approve', 'reject', 'submit'], true) || $requestId === '' || $barrier === '' || $appName === '' || $operationIdentity === '') {
    fwrite(STDERR, "Invalid worker configuration.\n");
    exit(2);
}
DB::statement("SET lock_timeout TO '10s'");
DB::statement("SET statement_timeout TO '30s'");
DB::select('SELECT set_config(?, ?, false)', ['application_name', $appName]);
$workerLabel = getenv('GF04C_WORKER_LABEL') ?: $action;
file_put_contents($barrier.'/pid-'.$workerLabel, (string) DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, LOCK_EX);

$signal = static function (string $name) use ($barrier): void {
    file_put_contents($barrier.'/'.$name, 'ready', LOCK_EX);
};
$wait = static function (string $name) use ($barrier): void {
    $deadline = microtime(true) + 15;
    while (! is_file($barrier.'/'.$name)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Concurrency test barrier timed out.');
        }
        usleep(10_000);
    }
};

$binding = new class($signal, $wait) implements ReviewerAuthorityBinding
{
    public function __construct(private Closure $signal, private Closure $wait) {}

    public function resolveCandidates(ApprovalStage $stage, ApprovalResolutionContext $context): array
    {
        return [['kind' => 'user', 'reference' => 'reviewer-1']];
    }

    public function isEligible(string $reviewerReference, ApprovalResolutionContext $context, string $targetReference, string $operation): bool
    {
        if (getenv('GF04C_HOLD_REVIEW') === '1') {
            ($this->signal)('review-locked');
            ($this->wait)('release');
        }

        return in_array($reviewerReference, ['reviewer-1', 'reviewer-2'], true);
    }

    public function safeReviewerView(string $reviewerReference, ApprovalResolutionContext $context): array
    {
        return ['eligible' => $reviewerReference === 'reviewer-1'];
    }
};

$operation = new class($action, $requestId, $operationIdentity, $binding, $signal, $wait) implements ApprovalOperationContract
{
    public function __construct(private string $action, private string $requestId, private string $operationIdentity, private ReviewerAuthorityBinding $binding,
        private Closure $signal, private Closure $wait) {}

    public function identity(): string
    {
        return $this->operationIdentity;
    }

    public function version(): int
    {
        return 1;
    }

    public function permissionReference(): string
    {
        return SessionAdministrationOperation::tryFrom($this->operationIdentity)?->value ?? 'orders.change.permission';
    }

    public function reviewerBinding(): ReviewerAuthorityBinding
    {
        return $this->binding;
    }

    public function conditionParameters(): array
    {
        return SessionAdministrationOperation::tryFrom($this->operationIdentity)?->conditionParameters() ?? [];
    }

    public function acquireEffectFence(): void
    {
        if (SessionAdministrationOperation::tryFrom($this->operationIdentity) !== null) {
            SecurityChangeFence::acquire();
        }
    }

    public function currentRequesterContext(ApprovalResolutionContext $actorContext, string $requesterReference): ?ApprovalResolutionContext
    {
        return ApprovalResolutionContext::fromVerifiedFacts($requesterReference, $actorContext->accountContext, $actorContext->businessContext,
            $actorContext->operation, $actorContext->targetReference, ['role-a'], [], [], false,
            $actorContext->governingEntity !== '' ? $actorContext->governingEntity : $actorContext->businessContext);
    }

    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void
    {
        if (in_array($action, ['withdrawal', 'invalidation', 'expiry'], true) && $context->actorReference === 'requester-1' && getenv('GF04C_HOLD_LIFECYCLE') === '1') {
            ($this->signal)('lifecycle-locked');
            ($this->wait)('release');
        }
    }

    private int $validationCalls = 0;

    public function validateRequest(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validationCalls++;
        if ($this->validationCalls === 2 && getenv('GF04C_HOLD_SUBMISSION') === '1') {
            ($this->signal)('submission-locked');
            ($this->wait)('release');
        }
    }

    /** @param array<string,mixed> $payload
     * @return non-empty-list<string>
     */
    public function effectKeys(ApprovalResolutionContext $context, array $payload): array
    {
        $qualifiedEffectKey = getenv('GF04C_EFFECT_KEY');
        if (is_string($qualifiedEffectKey) && preg_match('/^[a-f0-9]{64}$/D', $qualifiedEffectKey) === 1) {
            return [$qualifiedEffectKey];
        }
        if (SessionAdministrationOperation::tryFrom($this->operationIdentity) !== null) {
            return SessionAdministrationIntent::fromPayload(SessionAdministrationOperation::from($this->operationIdentity), $payload)->effectKeys();
        }

        return [hash('sha256', json_encode([
            $this->operationIdentity, $context->accountContext, $context->businessContext, $context->targetReference, $payload,
        ], JSON_THROW_ON_ERROR))];
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void {}

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        if (getenv('GF04C_SESSION_EFFECT') !== '1' && $this->action !== 'direct') {
            DB::table('approval_request_events')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'request_id' => $this->requestId,
                'event' => 'concurrency_effect', 'from_state' => null, 'to_state' => null,
                'actor_reference' => $context->actorReference, 'facts' => json_encode(['attempt_id' => $attemptId], JSON_THROW_ON_ERROR),
                'effective_at' => now(),
            ]);
            DB::table('business_legal_identities')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'legal_name' => 'GF-04C concurrency '.$this->requestId, 'legal_form' => 'Synthetic test record',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (getenv('GF04C_HOLD_EXECUTION') === '1') {
            ($this->signal)('mutation-ready');
            ($this->wait)('release');
        }

        if (getenv('GF04C_EXECUTION_MODE') === 'uncertain') {
            throw new UncertainExecution;
        }
        if (getenv('GF04C_EXECUTION_MODE') === 'rollback') {
            throw new RuntimeException('Synthetic mutation rollback');
        }

        return new ExecutionOutcome('concurrency-effect', []);
    }

    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        return ExecutionEvidence::noSuccess(now(), 'test-no-success');
    }
};

$sessionEffect = getenv('GF04C_SESSION_EFFECT') === '1';
/** @var array<string,mixed>|null $sessionPayload */
$sessionPayload = null;
if ($sessionEffect) {
    $encodedPayload = base64_decode((string) getenv('GF04C_SESSION_PAYLOAD'), true);
    if ($encodedPayload === false) {
        throw new RuntimeException('Invalid Session effect payload.');
    }
    $decodedPayload = json_decode($encodedPayload, true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($decodedPayload)) {
        throw new RuntimeException('Invalid Session effect payload.');
    }
    $sessionPayload = $decodedPayload;
}
$targetReference = $sessionEffect ? (string) ($sessionPayload['account'] ?? '') : 'target-concurrency';
$accountContext = getenv('GF04C_ACCOUNT_CONTEXT') ?: 'account-concurrency';
$businessContext = getenv('GF04C_BUSINESS_CONTEXT') ?: 'business-concurrency';
$actor = in_array($action, ['approve', 'reject'], true) ? (getenv('GF04C_REVIEWER') ?: 'reviewer-1')
    : ($action !== 'execute' ? 'requester-1' : 'reviewer-1');
$context = ApprovalResolutionContext::fromVerifiedFacts($actor, $accountContext, $businessContext, $operationIdentity,
    $targetReference, ['role-a'], governingEntity: $businessContext);
$registry = new ApprovalOperationRegistry;
if ($sessionEffect || (is_string(getenv('GF04C_EFFECT_KEY')) && getenv('GF04C_EFFECT_KEY') !== '')) {
    $registry->register($operation);
}
$service = new ApprovalService(new ApprovalPolicyResolver,
    new ExecutionTransaction(new EventRegistry), new AttemptReconciler, $registry);
file_put_contents($barrier.'/attempting-'.$workerLabel, 'ready', LOCK_EX);
try {
    if ($action === 'direct') {
        $payload = is_array($sessionPayload) ? $sessionPayload : ['race' => $appName];
        $key = getenv('GF04C_SESSION_REQUEST_KEY') ?: 'direct-'.$appName;
        $service->executeDirect($context, $key, $payload);
        file_put_contents($barrier.'/result-'.$appName, 'executed', LOCK_EX);
    } elseif ($action === 'submit') {
        $policies = (new ApprovalPolicyStore)->all();
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', random_bytes(16)), $context, ['race' => $appName], CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor), $operation, $policies);
        file_put_contents($barrier.'/submission-id', $submission->requestId, LOCK_EX);
        file_put_contents($barrier.'/result-'.$appName, 'submitted', LOCK_EX);
    } elseif ($action === 'execute') {
        $service->execute($requestId, $operation, $context);
        file_put_contents($barrier.'/result-'.$appName, 'executed', LOCK_EX);
    } elseif (in_array($action, ['approve', 'reject'], true)) {
        $state = $service->decide($requestId, $actor, ApprovalDecision::from($action), $operation, $context);
        file_put_contents($barrier.'/result-'.$appName, $state->value, LOCK_EX);
    } else {
        if ($action === 'policy') {
            DB::transaction(function () use ($requestId, $signal, $wait): void {
                $request = DB::table('approval_requests')->where('id', $requestId)->first();
                $requirements = json_decode((string) $request->frozen_requirements, true, flags: JSON_THROW_ON_ERROR);
                (new ApprovalPolicyStore)->transition(getenv('GF04C_POLICY_ID') ?: $requirements['policies'][0]['id'], ApprovalPolicyState::INACTIVE, 'fixture-admin', 'Concurrent policy change');
                if (getenv('GF04C_HOLD_LIFECYCLE') === '1') {
                    $signal('lifecycle-locked');
                    $wait('release');
                }
            });
            $result = 'policy_changed';
        } elseif ($action === 'expire') {
            CarbonImmutable::setTestNow(CarbonImmutable::parse((string) DB::table('approval_requests')->where('id', $requestId)->value('valid_until')));
            $service->expire($requestId, $operation, $context);
            $result = 'expired';
        } elseif ($action === 'invalidate') {
            $service->invalidate($requestId, $operation, $context);
            $result = 'invalidated';
        } else {
            $service->withdraw($requestId, $operation, $context);
            $result = 'withdrawn';
        }
        file_put_contents($barrier.'/result-'.$appName, $result, LOCK_EX);
    }
} catch (ApprovalSecureError) {
    file_put_contents($barrier.'/result-'.$appName, 'denied', LOCK_EX);
} catch (InvalidArgumentException) {
    file_put_contents($barrier.'/result-'.$appName, 'denied', LOCK_EX);
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Synthetic mutation rollback') {
        throw $error;
    }
    file_put_contents($barrier.'/result-'.$appName, 'rolled_back', LOCK_EX);
}
