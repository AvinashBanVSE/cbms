<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalSubmission;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Authorization\AdministrativePathGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

/** Internal authenticated owner entry. A request is always reloaded by exact working context and command. */
final readonly class RecoveryGateway
{
    public function __construct(
        private CentralAuthorization $authorization,
        private RestrictedProofs $proofs,
        private AdministrativePathGuard $lockout,
        private RecoveryEvents $events,
        private SessionLedger $sessions,
        private ExecutionTransaction $execution,
    ) {}

    public function submit(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $key,
        CarbonImmutable $from, CarbonImmutable $until): ApprovalSubmission
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, null, false,
            function (RecoveryApprovalOperation $operation, ApprovalService $service) use ($actor, $command, $key, $from, $until): ApprovalSubmission {
                $context = $operation->context(false);
                $operation->revalidate($context, $command->payload());
                ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

                return $service->submit(new ApprovalRequestInput($key, $context, $command->payload(), $from, $until,
                    $actor->account->value), $operation, (new ApprovalPolicyStore)->currentForContext($context));
            });
    }

    public function decide(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $id, ApprovalDecision $decision): ApprovalRequestState
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, $id, true,
            function (RecoveryApprovalOperation $operation, ApprovalService $service) use ($actor, $command, $id, $decision): ApprovalRequestState {
                $context = $operation->context(true);
                $command->assertTarget(true);

                return $service->decide($id, $actor->account->value, $decision, $operation, $context);
            });
    }

    /** @return array{id:CanonicalIdentifier,temporary:?string} Replay returns only the non-secret reference. */
    public function execute(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $key, ?string $id = null, bool $controlledRetry = false): array
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, $id, false,
            function (RecoveryApprovalOperation $operation, ApprovalService $service) use ($command, $key, $id, $controlledRetry): ?array {
                $context = $operation->context(false);
                if ($controlledRetry && $id === null && ! DB::table('execution_attempts')
                    ->where('owner', 'Approval')->where('operation', $command->operation)
                    ->where('context_key', $context->businessContext)->where('request_key', $key)
                    ->where('status', 'aborted')->exists()) {
                    throw new ApprovalSecureError;
                }
                if ($id !== null && ! DB::table('approval_requests')->where('id', $id)->where('request_key', $key)->exists()) {
                    throw new ApprovalSecureError;
                }
                try {
                    if ($id === null) {
                        $outcome = $service->executeDirect($context, $key, $command->payload(), $controlledRetry);
                    } else {
                        $outcome = DB::table('approval_requests')->where('id', $id)->value('state') === ApprovalRequestState::COMPLETED->value
                            ? $service->replayCompleted($id, $operation, $context)
                            : $service->execute($id, $operation, $context, $controlledRetry);
                    }
                } catch (ApprovalSecureError) {
                    // Commit coordinator-owned terminal or uncertainty evidence after its mutation savepoint rolled back.
                    return null;
                }
                $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $command->operation)
                    ->where('context_key', $context->businessContext)->where('request_key', $key)->value('id');
                if (! is_string($attempt) || $operation->authoritativeOutcome($context, $command->payload(), $attempt)->outcome !== 'success') {
                    throw new ApprovalSecureError;
                }

                return ['id' => CanonicalIdentifier::fromString($outcome), 'temporary' => $operation->takeTemporary()];
            });
    }

    /** Observe the exact uncertain request without issuing another credential. Retry requires independent noncommit evidence. */
    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $id, bool $retryPermitted = false): ExecutionEvidence
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, $id, false,
            fn (RecoveryApprovalOperation $operation, ApprovalService $service): ExecutionEvidence => $service->reconcile($id, $operation, $operation->context(false), $retryPermitted));
    }

    /** Reconcile a direct uncertain recovery attempt without issuing another credential. */
    public function reconcileDirect(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $requestKey,
        bool $retryPermitted = false): ExecutionEvidence
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, null, false,
            fn (RecoveryApprovalOperation $operation, ApprovalService $service): ExecutionEvidence => $service->reconcileDirect($requestKey, $operation, $operation->context(false), $command->payload(), $retryPermitted));
    }

    /**
     * The security transaction owns the challenge. Domain failure rolls back only the savepoint.
     * A null execution outcome retains the coordinator's terminal or uncertainty evidence.
     *
     * @template T of array{id:CanonicalIdentifier,temporary:?string}|ApprovalSubmission|ApprovalRequestState|ExecutionEvidence
     *
     * @param  Closure(RecoveryApprovalOperation,ApprovalService): (T|null)  $work
     * @return T
     */
    private function authenticated(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, ?string $id, bool $review,
        Closure $work): mixed
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $review, $work) {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, $id, $review);
            if ($bound === null) {
                return null;
            }
            try {
                return DB::transaction(fn () => $work(...$bound));
            } catch (Throwable $failure) {
                return $failure;
            }
        }, 3);
        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result ?? throw new ApprovalSecureError;
    }

    /** @return array{RecoveryApprovalOperation,ApprovalService}|null */
    private function bind(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, ?string $id, bool $review = false): ?array
    {
        SecurityChangeFence::acquire();
        $this->authorization->assertAuthenticated($actor, $session, $secret);
        $requester = $actor->account;
        if ($id !== null) {
            try {
                $requestId = CanonicalIdentifier::fromString($id)->value;
            } catch (InvalidArgumentException) {
                throw new ApprovalSecureError;
            }
            $reference = DB::table('approval_requests')->where('id', $requestId)
                ->where('business_context', $actor->context->value)->where('operation', $command->operation)
                ->where('target_reference', $command->target())
                ->whereRaw('frozen_payload = CAST(? AS jsonb)', [json_encode($command->payload(), JSON_THROW_ON_ERROR)])
                ->value('requester_reference');
            if (! is_string($reference)) {
                throw new ApprovalSecureError;
            }
            try {
                $requester = CanonicalIdentifier::fromString($reference);
            } catch (InvalidArgumentException) {
                throw new ApprovalSecureError;
            }
        }
        $operation = RecoveryApprovalOperation::authenticate($this->authorization, $this->sessions, $this->proofs, $this->lockout,
            $this->events, $command, $requester, $actor, $session, $secret, $proof, $id, $review);
        if ($operation === null) {
            return null;
        }
        $registry = new ApprovalOperationRegistry($this->authorization->operationRegistry());
        $registry->register($operation);

        return [$operation, new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry)];
    }
}
