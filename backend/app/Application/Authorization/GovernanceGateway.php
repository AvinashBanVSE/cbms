<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalSubmission;
use App\Application\DataProtection\ProtectionApprovalOperation;
use App\Application\DataProtection\ProtectionCommand;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Internal authenticated owner entry. A request is always reloaded by exact working context and command. */
readonly class GovernanceGateway
{
    public function __construct(
        private CentralAuthorization $authorization,
        private AuthorizationCatalogue $catalogue,
        private ?AdministrativeLockout $lockout,
        private SessionLedger $sessions,
        private ExecutionTransaction $execution,
    ) {}

    public function submit(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RoleCommand|ProtectionCommand $command, string $key,
        CarbonImmutable $from, CarbonImmutable $until, ?string $nestedOperation = null): ApprovalSubmission
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $key, $from, $until, $nestedOperation): ?ApprovalSubmission {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, null, $nestedOperation);
            if ($bound === null) {
                return null;
            }
            [$operation, $service] = $bound;
            $context = $operation->context(false);
            $operation->revalidate($context, $command->payload());
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

            $requestKey = $nestedOperation === null ? $key : RoleApprovalOperation::nestedKey($key, $nestedOperation);

            return $service->submit(new ApprovalRequestInput($requestKey, $context, $command->payload(), $from, $until,
                $actor->account->value), $operation, (new ApprovalPolicyStore)->currentForContext($context));
        }, 3);

        return $result ?? throw new InvalidArgumentException('Governance proof unavailable.');
    }

    public function decide(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RoleCommand|ProtectionCommand $command, string $id, ApprovalDecision $decision,
        ?string $nestedOperation = null): ApprovalRequestState
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $decision, $nestedOperation): ?ApprovalRequestState {
            $bound = $this->bind($actor, $session, $secret, $proof, $command, $id, $nestedOperation);
            if ($bound === null) {
                return null;
            }
            [$operation, $service] = $bound;
            $context = $operation->context(true);
            if ($command instanceof RoleCommand && $operation instanceof RoleApprovalOperation) {
                $command->selections($this->catalogue, new RoleTemplates($this->catalogue, $operation), true);
            } elseif ($command instanceof ProtectionCommand && $operation instanceof ProtectionApprovalOperation) {
                $command->preview($operation->requesterId());
            }

            return $service->decide($id, $actor->account->value, $decision, $operation, $context);
        }, 3);

        return $result ?? throw new InvalidArgumentException('Governance proof unavailable.');
    }

    /** A direct request uses its idempotency key. Approved execution uses only the original frozen key.
     * @param  array<string,string>  $nestedRequests  Exact separately reviewed creation or Clearance request references.
     */
    public function execute(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RoleCommand|ProtectionCommand $command, string $key, ?string $id = null,
        array $nestedRequests = []): string
    {
        $proofRejected = false;
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $key, $id, $nestedRequests, &$proofRejected): ?string {
            $proofRejected = false;
            $bound = $this->bind($actor, $session, $secret, $proof, $command, $id, executionKey: $key, nestedRequests: $nestedRequests);
            if ($bound === null) {
                $proofRejected = true;

                return null;
            }
            [$operation, $service] = $bound;
            $context = $operation->context(false);
            if ($id !== null && ! DB::table('approval_requests')->where('id', $id)->where('request_key', $key)->exists()) {
                throw new ApprovalSecureError;
            }
            try {
                if ($id !== null) {
                    return DB::table('approval_requests')->where('id', $id)->value('state') === ApprovalRequestState::COMPLETED->value
                        ? $service->replayCompleted($id, $operation, $context)
                        : $service->execute($id, $operation, $context);
                }
                $outcome = $service->executeDirect($context, $key, $command->payload());
            } catch (ApprovalSecureError) {
                // Commit coordinator-owned terminal or uncertainty evidence after its mutation savepoint rolled back.
                return null;
            }
            $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $command->operation)
                ->where('context_key', $context->businessContext)->where('request_key', $key)->value('id');
            if (! is_string($attempt) || $operation->authoritativeOutcome($context, $command->payload(), $attempt)->outcome !== 'success') {
                throw new ApprovalSecureError;
            }

            return $outcome;
        }, 3);

        if ($proofRejected) {
            throw new InvalidArgumentException('Governance proof unavailable.');
        }

        return $result ?? throw new ApprovalSecureError;
    }

    /** @param array<string,string> $nestedRequests
     * @return array{RoleApprovalOperation|ProtectionApprovalOperation,ApprovalService}|null
     */
    private function bind(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, RoleCommand|ProtectionCommand $command, ?string $id,
        ?string $nestedOperation = null, ?string $executionKey = null, array $nestedRequests = []): ?array
    {
        SecurityChangeFence::acquire();
        if ($command instanceof ProtectionCommand && ($nestedOperation !== null || $nestedRequests !== [])) {
            throw new ApprovalSecureError;
        }
        $this->authorization->assertAuthenticated($actor, $session, $secret);
        $requester = $actor->account;
        if ($id !== null) {
            try {
                $requestId = CanonicalIdentifier::fromString($id)->value;
            } catch (InvalidArgumentException) {
                throw new ApprovalSecureError;
            }
            $reference = DB::table('approval_requests')->where('id', $requestId)
                ->where('business_context', $actor->context->value)->where('operation', $nestedOperation ?? $command->operation)
                ->where('target_reference', $command instanceof RoleCommand ? $command->target($nestedOperation) : $command->target())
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
        $operation = $command instanceof ProtectionCommand
            ? ProtectionApprovalOperation::authenticate($this->authorization, $command, $requester, $actor, $session, $secret, $id, $this->sessions, $proof)
            : RoleApprovalOperation::authenticate($this->authorization, $this->catalogue, $this->lockout ?? throw new ApprovalSecureError, $command,
                $requester, $actor, $session, $secret, $id, $this->sessions, $proof,
                $this->execution, $nestedOperation, $executionKey, $nestedRequests);
        if ($operation === null) {
            return null;
        }
        $registry = new ApprovalOperationRegistry($this->authorization->operationRegistry());
        $registry->register($operation);

        return [$operation, new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry)];
    }
}
