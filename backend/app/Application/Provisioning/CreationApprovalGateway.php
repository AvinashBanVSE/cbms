<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\AccountIdentity\InitialAccount;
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
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

/** Internal authenticated owner entry. A request is always reloaded by exact working context and command. */
final readonly class CreationApprovalGateway
{
    public function __construct(
        private CentralAuthorization $authorization,
        private AtomicCreationContract $creation,
        private SessionLedger $sessions,
        private ExecutionTransaction $execution,
    ) {}

    public function submit(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationIntent $command, string $key,
        CarbonImmutable $from, CarbonImmutable $until): ApprovalSubmission
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, null, false,
            function (CreationApprovalOperation $operation, ApprovalService $service) use ($actor, $command, $key, $from, $until): ApprovalSubmission {
                $context = $operation->context(false);
                $operation->revalidate($context, $command->payload());
                ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

                return $service->submit(new ApprovalRequestInput($key, $context, $command->payload(), $from, $until,
                    $actor->account->value), $operation, (new ApprovalPolicyStore)->currentForContext($context));
            });
    }

    public function decide(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationIntent $command, string $id, ApprovalDecision $decision): ApprovalRequestState
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, $id, true,
            function (CreationApprovalOperation $operation, ApprovalService $service) use ($actor, $id, $decision): ApprovalRequestState {
                $context = $operation->context(true);

                return $service->decide($id, $actor->account->value, $decision, $operation, $context);
            });
    }

    /**
     * @param  callable(string): CanonicalIdentifier  $identityWrite
     */
    public function assemble(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationIntent $command, string $key, string $id,
        callable $identityWrite, InitialAccount $accountWrite, bool $controlledRetry = false): CanonicalIdentifier
    {
        $write = function () use ($command, $actor, $id, $identityWrite, $accountWrite, $session, $secret): CanonicalIdentifier {
            $plan = $command->plan;
            $result = $this->creation->assemble($plan, $actor, $command->operation, $command->domainKey($id), $command->domainFingerprint($id),
                $identityWrite, function (CanonicalIdentifier $business, string $attempt) use ($accountWrite, $plan, $actor, $session, $secret): CanonicalIdentifier {
                    $account = $accountWrite->write($actor, $plan, $attempt);
                    $this->authorization->provisioning($actor, $session, $secret, $plan, $account);

                    return $account;
                });
            $this->authorization->creationAuthority($actor, $session, $secret, $plan);

            return $result;
        };

        return $this->authenticated($actor, $session, $secret, $proof, $command, $id, false,
            function (CreationApprovalOperation $operation, ApprovalService $service) use ($actor, $command, $key, $id, $accountWrite, $controlledRetry): ?CanonicalIdentifier {
                $accountWrite->assertMatches($command->plan);
                $context = $operation->context(false);
                $state = DB::table('approval_requests')->where('id', $id)->where('request_key', $key)->lockForUpdate()->value('state');
                if ($state === null) {
                    throw new ApprovalSecureError;
                }
                $replay = $state === ApprovalRequestState::COMPLETED->value;
                try {
                    $outcome = $replay ? $service->replayCompleted($id, $operation, $context) : $service->execute($id, $operation, $context, $controlledRetry);
                } catch (ApprovalSecureError) {
                    return null;
                }
                if ($replay) {
                    $this->creation->assertReplay($actor, $command->plan);
                }

                return CanonicalIdentifier::fromString($outcome);
            }, $write);
    }

    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationIntent $command, string $id, bool $retryPermitted = false): ExecutionEvidence
    {
        return $this->authenticated($actor, $session, $secret, $proof, $command, $id, false,
            fn (CreationApprovalOperation $operation, ApprovalService $service): ExecutionEvidence => $service->reconcile($id, $operation, $operation->context(false), $retryPermitted));
    }

    /**
     * The security transaction owns the challenge. Domain failure rolls back only the savepoint.
     * A null execution outcome retains the coordinator's terminal or uncertainty evidence.
     *
     * @template T of CanonicalIdentifier|ApprovalSubmission|ApprovalRequestState|ExecutionEvidence
     *
     * @param  Closure(CreationApprovalOperation,ApprovalService): (T|null)  $work
     * @param  (Closure():CanonicalIdentifier)|null  $write
     * @return T
     */
    private function authenticated(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationIntent $command, ?string $id, bool $review,
        Closure $work, ?Closure $write = null): mixed
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $review, $work, $write) {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, $id, $review, $write);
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

    /** @param (Closure():CanonicalIdentifier)|null $write
     * @return array{CreationApprovalOperation,ApprovalService}|null */
    private function bind(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationIntent $command, ?string $id, bool $review, ?Closure $write): ?array
    {
        SecurityChangeFence::acquire();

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
        $operation = CreationApprovalOperation::authenticate($this->authorization, $this->sessions, $command, $requester, $actor, $session, $secret, $proof, $id, $review, $write);
        if ($operation === null) {
            return null;
        }
        $registry = new ApprovalOperationRegistry($this->authorization->operationRegistry());
        $registry->register($operation);

        return [$operation, new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry)];
    }
}
