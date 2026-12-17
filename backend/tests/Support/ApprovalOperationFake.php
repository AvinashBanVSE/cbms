<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\AtomicNoncommitProbe;
use App\Application\Approval\DirectExecutionOutcome;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Approval\UncertainExecution;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Security\SessionAdministrationIntent;
use App\Application\Security\SessionAdministrationOperation;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ApprovalOperationFake implements ApprovalOperationContract, AtomicNoncommitProbe, DirectExecutionOutcome
{
    public string $mode = 'success';

    public string $identityValue = 'orders.change';

    /** @var array<string,ApprovalConditionParameter> */
    public array $conditionParameterDefinitions = [];

    public int $calls = 0;

    /** @var array<string,mixed> */
    public array $executedPayload = [];

    public ApprovalBindingFake $binding;

    public ?ExecutionEvidence $evidence = null;

    public ?CarbonImmutable $advanceAtRevalidate = null;

    /** @var list<string>|null */
    public ?array $currentRequesterRoles = null;

    public bool $currentRequesterEvidenceAvailable = true;

    public bool $currentProtectedOwner = false;

    /** @var array<string,mixed>|null */
    public ?array $currentFacts = null;

    /** @var list<string>|null */
    public ?array $requiredValidationRoles = null;

    /** @var list<string> */
    public array $deniedLifecycleActions = [];

    /** @var non-empty-list<string>|null */
    public ?array $effectKeyValues = null;

    /** @var array<string,list<string>> */
    public array $authorizedLifecycleActorsByAction = [];

    public function __construct()
    {
        $this->binding = new ApprovalBindingFake;
    }

    public function identity(): string
    {
        return $this->identityValue;
    }

    public function version(): int
    {
        return 1;
    }

    public function permissionReference(): string
    {
        return 'orders.change.permission';
    }

    public function reviewerBinding(): ReviewerAuthorityBinding
    {
        return $this->binding;
    }

    public function conditionParameters(): array
    {
        return $this->conditionParameterDefinitions;
    }

    public function acquireEffectFence(): void
    {
        if (SessionAdministrationOperation::tryFrom($this->identity()) !== null) {
            SecurityChangeFence::acquire();
        }
    }

    public function currentRequesterContext(ApprovalResolutionContext $actorContext, string $requesterReference): ?ApprovalResolutionContext
    {
        if (! $this->currentRequesterEvidenceAvailable) {
            return null;
        }

        return ApprovalResolutionContext::fromVerifiedFacts(
            $requesterReference, $actorContext->accountContext, $actorContext->businessContext,
            $actorContext->operation, $actorContext->targetReference,
            $this->currentRequesterRoles ?? $actorContext->roleReferences,
            $actorContext->beneficiaryReferences, $this->currentFacts ?? $actorContext->facts, $this->currentProtectedOwner,
            $actorContext->governingEntity !== '' ? $actorContext->governingEntity : $actorContext->businessContext,
        );
    }

    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void
    {
        if (in_array($action, $this->deniedLifecycleActions, true)
            || (isset($this->authorizedLifecycleActorsByAction[$action])
                && ! in_array($context->actorReference, $this->authorizedLifecycleActorsByAction[$action], true))) {
            throw new ApprovalSecureError;
        }
    }

    public function validateRequest(ApprovalResolutionContext $context, array $payload): void
    {
        if ($this->requiredValidationRoles !== null && $context->roleReferences !== $this->requiredValidationRoles) {
            throw new ApprovalSecureError;
        }
    }

    /** @param array<string,mixed> $payload
     * @return non-empty-list<string>
     */
    public function effectKeys(ApprovalResolutionContext $context, array $payload): array
    {
        $session = SessionAdministrationOperation::tryFrom($this->identity());
        if ($session !== null) {
            return SessionAdministrationIntent::fromPayload($session, $payload)->effectKeys();
        }

        return $this->effectKeyValues ?? [hash('sha256', json_encode([
            $this->identity(), $context->accountContext, $context->businessContext, $context->targetReference, $payload,
        ], JSON_THROW_ON_ERROR))];
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        if ($this->advanceAtRevalidate !== null) {
            CarbonImmutable::setTestNow($this->advanceAtRevalidate);
        }
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->calls++;
        $this->executedPayload = $payload;
        if ($this->mode === 'uncertain') {
            throw new UncertainExecution;
        }

        return new ExecutionOutcome('result', []);
    }

    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        return $this->evidence ?? ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'no-success');
    }

    public function provesNoncommit(string $attemptId): bool
    {
        return ! DB::table('mandatory_audit')->where('attempt_id', $attemptId)->exists()
            && ! DB::table('durable_outbox')->where('attempt_id', $attemptId)->exists();
    }

    public function directOutcome(ApprovalResolutionContext $context, array $payload, CanonicalIdentifier $attempt): ExecutionEvidence
    {
        return $this->evidence ?? ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'direct-no-success');
    }
}
