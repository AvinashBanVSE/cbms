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
use App\Application\Authorization\AdministrativePathGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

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
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $key, $from, $until): ?ApprovalSubmission {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, null);
            if ($bound === null) {
                return null;
            }
            [$operation, $service] = $bound;
            $context = $operation->context(false);
            $operation->revalidate($context, $command->payload());
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

            return $service->submit(new ApprovalRequestInput($key, $context, $command->payload(), $from, $until,
                $actor->account->value), $operation, (new ApprovalPolicyStore)->currentForContext($context));
        }, 3);

        return $result ?? throw new ApprovalSecureError;
    }

    public function decide(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $id, ApprovalDecision $decision): ApprovalRequestState
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $decision): ?ApprovalRequestState {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, $id, true);
            if ($bound === null) {
                return null;
            }
            [$operation, $service] = $bound;
            $context = $operation->context(true);
            $command->assertTarget(true);

            return $service->decide($id, $actor->account->value, $decision, $operation, $context);
        }, 3);

        return $result ?? throw new ApprovalSecureError;
    }

    /** @return array{id:CanonicalIdentifier,temporary:?string} Replay returns only the non-secret reference. */
    public function execute(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RecoveryCommand $command, string $key, ?string $id = null): array
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $key, $id): ?array {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, $id);
            if ($bound === null) {
                return null;
            }
            [$operation, $service] = $bound;
            $context = $operation->context(false);
            if ($id !== null && ! DB::table('approval_requests')->where('id', $id)->where('request_key', $key)->exists()) {
                throw new ApprovalSecureError;
            }
            try {
                if ($id === null) {
                    $outcome = $service->executeDirect($context, $key, $command->payload());
                } else {
                    $outcome = DB::table('approval_requests')->where('id', $id)->value('state') === ApprovalRequestState::COMPLETED->value
                        ? $service->replayCompleted($id, $operation, $context)
                        : $service->execute($id, $operation, $context);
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
        }, 3);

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
            $reference = DB::table('approval_requests')->where('id', CanonicalIdentifier::fromString($id)->value)
                ->where('business_context', $actor->context->value)->where('operation', $command->operation)
                ->where('target_reference', $command->target())
                ->whereRaw('frozen_payload = CAST(? AS jsonb)', [json_encode($command->payload(), JSON_THROW_ON_ERROR)])
                ->value('requester_reference');
            $requester = is_string($reference) ? CanonicalIdentifier::fromString($reference) : throw new ApprovalSecureError;
        }
        $operation = RecoveryApprovalOperation::authenticate($this->authorization, $this->sessions, $this->proofs, $this->lockout,
            $this->events, $command, $requester, $actor, $session, $secret, $proof, $id, $review);
        if ($operation === null) {
            return null;
        }
        $registry = new ApprovalOperationRegistry;
        $registry->register($operation);

        return [$operation, new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry)];
    }
}
