<?php

declare(strict_types=1);

namespace App\Application\Configuration;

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
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** Internal entry only. Each invocation owns the security fence and an isolated operation registry. */
final readonly class ConfigurationApprovalGateway
{
    public function __construct(
        private CentralAuthorization $authorization,
        private DataProtectionAccess $protection,
        private DatabaseConfigurationFreshProof $proofs,
        private SessionPolicyWriter $sessions,
        private SecurityPolicyWriter $security,
        private ExecutionTransaction $execution,
    ) {}

    public function submit(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command,
        string $key, CarbonImmutable $from, CarbonImmutable $until): ApprovalSubmission
    {
        return DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $key, $from, $until): ApprovalSubmission {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            $this->proofs->verify($actor, $session, $secret, $proof);
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command, $actor->account, $actor->context, null);
            $context = $operation->context($actor->account, false);
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

            return $this->coordinator($operation)->submit(new ApprovalRequestInput($key, $context, $command->payload(),
                $from, $until, $actor->account->value), $operation, (new ApprovalPolicyStore)->currentForContext($context));
        }, 3);
    }

    public function decide(TrustedContext $reviewer, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command,
        string $id, ApprovalDecision $decision): ApprovalRequestState
    {
        return DB::transaction(function () use ($reviewer, $session, $secret, $proof, $command, $id, $decision): ApprovalRequestState {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($reviewer, $session, $secret);
            $this->proofs->verify($reviewer, $session, $secret, $proof);
            $requester = $this->requester($reviewer, $command, $id);
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command, $requester, $reviewer->context, $id);
            $context = $operation->context($reviewer->account, true);
            $command->assertCurrent();

            return $this->coordinator($operation)->decide($id, $reviewer->account->value, $decision, $operation, $context);
        }, 3);
    }

    /** A secure denial after a coordinator transition must commit its uncertainty or invalidation evidence. */
    public function execute(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command, string $id, bool $controlledRetry = false): string
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $controlledRetry): ?string {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            if ($this->requester($actor, $command, $id)->value !== $actor->account->value) {
                throw new ApprovalSecureError;
            }
            $write = function (string $key) use ($actor, $session, $secret, $proof, $command): string {
                $change = $command->change;

                return $change instanceof SessionPolicyChange
                    ? $this->sessions->execute($actor, $session, $secret, $command->target, $change, $key, $proof)
                    : $this->security->execute($actor, $session, $secret, $command->target, $change, $key, $proof);
            };
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command,
                $actor->account, $actor->context, $id, $write);
            $context = $operation->context($actor->account, false);
            $service = $this->coordinator($operation);
            if (DB::table('approval_requests')->where('id', $id)->value('state') === ApprovalRequestState::COMPLETED->value) {
                $this->proofs->verify($actor, $session, $secret, $proof);

                return $service->replayCompleted($id, $operation, $context);
            }
            try {
                // Only the owning writer consumes the current MFA challenge during mutation.
                return $service->execute($id, $operation, $context, $controlledRetry);
            } catch (ApprovalSecureError) {
                return null;
            }
        }, 3);

        return $result ?? throw new ApprovalSecureError;
    }

    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command, string $id, bool $retryPermitted = false): ExecutionEvidence
    {
        return DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $retryPermitted): ExecutionEvidence {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            $this->proofs->verify($actor, $session, $secret, $proof);
            $requester = $this->requester($actor, $command, $id);
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command, $requester, $actor->context, $id);

            return $this->coordinator($operation)->reconcile($id, $operation, $operation->context($actor->account, false), $retryPermitted);
        }, 3);
    }

    private function requester(TrustedContext $actor, ConfigurationCommand $command, string $id): CanonicalIdentifier
    {
        $requester = DB::table('approval_requests')->where('id', CanonicalIdentifier::fromString($id)->value)
            ->where('business_context', $actor->context->value)->where('operation', $command->change->operation->value)
            ->where('target_reference', $command->target->id->value)
            ->whereRaw('frozen_payload = CAST(? AS jsonb)', [json_encode($command->payload(), JSON_THROW_ON_ERROR)])
            ->value('requester_reference');

        return is_string($requester) ? CanonicalIdentifier::fromString($requester) : throw new ApprovalSecureError;
    }

    private function coordinator(ConfigurationApprovalOperation $operation): ApprovalService
    {
        $registry = new ApprovalOperationRegistry;
        $registry->register($operation);

        return new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry);
    }
}
