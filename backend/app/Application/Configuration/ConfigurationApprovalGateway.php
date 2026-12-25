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
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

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
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $key, $from, $until): ?ApprovalSubmission {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            if ($this->proofs->attempt($actor, $session, $secret, $proof) === null) {
                return null;
            }
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command, $actor->account, $actor->context, null);
            $context = $operation->context($actor->account, false);
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

            return $this->coordinator($operation)->submit(new ApprovalRequestInput($key, $context, $command->payload(),
                $from, $until, $actor->account->value), $operation, (new ApprovalPolicyStore)->currentForContext($context));
        }, 3);

        return $result ?? throw new InvalidArgumentException('Configuration proof unavailable.');
    }

    public function decide(TrustedContext $reviewer, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command,
        string $id, ApprovalDecision $decision): ApprovalRequestState
    {
        $result = DB::transaction(function () use ($reviewer, $session, $secret, $proof, $command, $id, $decision): ?ApprovalRequestState {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($reviewer, $session, $secret);
            if ($this->proofs->attempt($reviewer, $session, $secret, $proof) === null) {
                return null;
            }
            $requester = $this->requester($reviewer, $command, $id);
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command, $requester, $reviewer->context, $id);
            $context = $operation->context($reviewer->account, true);
            $command->assertCurrent();

            return $this->coordinator($operation)->decide($id, $reviewer->account->value, $decision, $operation, $context);
        }, 3);

        return $result ?? throw new InvalidArgumentException('Configuration proof unavailable.');
    }

    /** A secure denial after a coordinator transition must commit its uncertainty or invalidation evidence. */
    public function execute(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command, string $id, bool $controlledRetry = false): string
    {
        $failure = null;
        $proofRejected = false;
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $controlledRetry, &$failure, &$proofRejected): ?string {
            $failure = null;
            $proofRejected = false;
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            if ($this->requester($actor, $command, $id)->value !== $actor->account->value) {
                throw new ApprovalSecureError;
            }
            $change = $command->change;
            $write = $change instanceof SessionPolicyChange
                ? $this->sessions->issuer($actor, $session, $secret, $command->target, $change, $proof)
                : $this->security->issuer($actor, $session, $secret, $command->target, $change, $proof);
            if ($write === null) {
                $proofRejected = true;

                return null;
            }
            try {
                $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command,
                    $actor->account, $actor->context, $id, $write);
                $context = $operation->context($actor->account, false);
                $service = $this->coordinator($operation);
                if (DB::table('approval_requests')->where('id', $id)->value('state') === ApprovalRequestState::COMPLETED->value) {
                    return $service->replayCompleted($id, $operation, $context);
                }

                return $service->execute($id, $operation, $context, $controlledRetry);
            } catch (ApprovalSecureError) {
                return null;
            } catch (Throwable $error) {
                $failure = $error;

                return null;
            }
        }, 3);
        if ($failure !== null) {
            throw $failure;
        }
        if ($proofRejected) {
            throw new InvalidArgumentException('Configuration proof unavailable.');
        }

        return $result ?? throw new ApprovalSecureError;
    }

    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command, string $id, bool $retryPermitted = false): ExecutionEvidence
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $command, $id, $retryPermitted): ?ExecutionEvidence {
            SessionSettings::serializePolicy();
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            if ($this->proofs->attempt($actor, $session, $secret, $proof) === null) {
                return null;
            }
            $requester = $this->requester($actor, $command, $id);
            $operation = new ConfigurationApprovalOperation($this->authorization, $this->protection, $command, $requester, $actor->context, $id);

            return $this->coordinator($operation)->reconcile($id, $operation, $operation->context($actor->account, false), $retryPermitted);
        }, 3);

        return $result ?? throw new InvalidArgumentException('Configuration proof unavailable.');
    }

    private function requester(TrustedContext $actor, ConfigurationCommand $command, string $id): CanonicalIdentifier
    {
        try {
            $requestId = CanonicalIdentifier::fromString($id)->value;
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
        /** @var object{requester_reference:string,account_context:string,business_context:string,governing_entity:string,frozen_contract:string}|null $request */
        $request = DB::table('approval_requests')->where('id', $requestId)
            ->where('business_context', $actor->context->value)->where('operation', $command->change->operation->value)
            ->where('target_reference', $command->target->id->value)
            ->whereRaw('frozen_payload = CAST(? AS jsonb)', [json_encode($command->payload(), JSON_THROW_ON_ERROR)])
            ->first(['requester_reference', 'account_context', 'business_context', 'governing_entity', 'frozen_contract']);

        if ($request === null) {
            throw new ApprovalSecureError;
        }
        try {
            /** @var array<string,mixed> $contract */
            $contract = json_decode($request->frozen_contract, true, flags: JSON_THROW_ON_ERROR);
            $working = (new AuthorityScope)->resolve($actor->context);
        } catch (Throwable) {
            throw new ApprovalSecureError;
        }
        if ($request->account_context !== $working->type || $request->business_context !== $working->id->value
            || $request->governing_entity !== $working->id->value
            || ($contract['account_context'] ?? null) !== $request->account_context
            || ($contract['business_context'] ?? null) !== $request->business_context
            || ($contract['governing_entity'] ?? null) !== $request->governing_entity
            || ($contract['identity'] ?? null) !== $command->change->operation->value
            || ($contract['target'] ?? null) !== $command->target->id->value) {
            throw new ApprovalSecureError;
        }

        try {
            return CanonicalIdentifier::fromString($request->requester_reference);
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
    }

    private function coordinator(ConfigurationApprovalOperation $operation): ApprovalService
    {
        $registry = new ApprovalOperationRegistry($this->authorization->operationRegistry());
        $registry->register($operation);

        return new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry);
    }
}
