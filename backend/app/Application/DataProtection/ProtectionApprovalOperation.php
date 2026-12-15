<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\GovernanceBinding;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\ProtectedRoleIdentity;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final class ProtectionApprovalOperation implements ApprovalOperationContract, DataProtectionChangeAuthority, ReviewerAuthorityBinding
{
    use GovernanceBinding;

    private readonly RoleOwner $working;

    private readonly int $transaction;

    private ?DataProtectionChange $expected = null;

    /** @var array<string,array{type:string,id:string,ceiling_id?:string}> */
    private array $sources = [];

    private function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly ProtectionCommand $command,
        private readonly CanonicalIdentifier $requester,
        private readonly TrustedContext $actor,
        private readonly ?string $requestId,
    ) {
        SecurityChangeFence::assertHeld();
        $this->working = (new AuthorityScope)->resolve($actor->context);
        $this->transaction = $this->transactionId();
    }

    /** Return failure without rolling back the account-wide challenge counter. */
    public static function authenticate(CentralAuthorization $authorization, ProtectionCommand $command,
        CanonicalIdentifier $requester, TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, ?string $requestId, SessionLedger $sessions,
        #[SensitiveParameter] SessionAdministrationProof $proof): ?self
    {
        SecurityChangeFence::assertHeld();
        $authorization->assertAuthenticated($actor, $session, $secret);
        if (! $sessions->verifyCurrentFactors($actor->account, $session, $secret, $proof->password, $proof->mfaCode)) {
            return null;
        }

        return new self($authorization, $command, $requester, $actor, $requestId);
    }

    public function requesterId(): CanonicalIdentifier
    {
        return $this->requester;
    }

    public function conditionParameters(): array
    {
        $count = new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [
            ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL,
        ]);

        return ['affected_accounts' => $count];
    }

    private function resolve(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        $change = $this->command->current($this->requester);
        $this->sources = [];
        $this->check($change);
        $beneficiaries = $change->targetBusiness === null ? $change->affectedAccounts : [];
        if ($review) {
            if ($account->value === $this->requester->value || in_array($account->value, $beneficiaries, true)) {
                throw new ApprovalSecureError;
            }
            $this->authorization->protectionCandidate($account, $this->working->id,
                str_replace('.', '.review_', $this->identity()), $change->owner, classificationTarget: $change->targetBusiness);
        }
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $this->working->type)->where('role.owner_id', $this->working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        $context = ApprovalResolutionContext::fromVerifiedFacts($account->value, $this->working->type, $this->working->id->value,
            $this->identity(), $this->command->target(), $roles, $beneficiaries,
            ['affected_accounts' => count($change->affectedAccounts)],
            $this->working->type === 'main' && ProtectedRoleIdentity::current($this->working->id, $account) !== null, $this->working->id->value);
        if (! $review && in_array($change->operation, ['clearances.grant', 'clearances.modify'], true)
            && ($this->command->grant?->subjectKind === 'role'
                || DB::table('sensitive_clearance_grants')->where('id', $change->record->value)->where('subject_kind', 'role')->exists())) {
            $this->check(new DataProtectionChange('clearances.expand', $change->owner, $change->record,
                $change->before, $change->after, $change->affectedAccounts, $change->actor, $change->reason));
            $nested = ApprovalResolutionContext::fromVerifiedFacts($context->actorReference, $context->accountContext,
                $context->businessContext, 'clearances.expand', $this->command->target(), $context->roleReferences,
                $context->beneficiaryReferences, $context->facts, $context->protectedOwner, $context->governingEntity);
            ApprovalPolicyStore::lockApplicability($nested->accountContext, $nested->businessContext, 'clearances.expand');
            if (! $context->protectedOwner && (new ApprovalPolicyResolver)->resolve($nested,
                (new ApprovalPolicyStore)->currentForContext($nested), $this->conditionParameters())->required) {
                throw new ApprovalSecureError;
            }
        }

        return $context;
    }

    private function check(DataProtectionChange $change): void
    {
        $this->sources[$change->operation] = AuthenticatedDataProtectionChange::candidate($this->authorization,
            new ClearanceManagementCeilings($this->authorization), FoundationDataElements::registry(),
            $this->requester, $this->working->id, $change);
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
        $this->command->preview($this->requester);
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        if (! DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->where('status', 'pending')->exists()) {
            throw new ApprovalSecureError;
        }
        $this->expected = $this->command->preview($this->requester);
        try {
            $result = $this->command->apply($this->requester, $this);
        } finally {
            $this->expected = null;
        }
        if (! $this->hasHistory($result)) {
            throw new ApprovalSecureError;
        }

        return new ExecutionOutcome($result, ['sources' => $this->sources, 'owner' => $this->command->owner->id->value,
            'reason' => $this->command->reason, 'impact' => $context->facts, 'version' => $this->command->version,
            'command_hash' => hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))]);
    }

    public function authorize(DataProtectionChange $change): void
    {
        SecurityChangeFence::assertHeld();
        $expected = $this->expected ?? throw new ApprovalSecureError;
        if ($change->operation === 'clearances.expand') {
            $expected = new DataProtectionChange('clearances.expand', $expected->owner, $expected->record,
                $expected->before, $expected->after, $expected->affectedAccounts, $expected->actor, $expected->reason);
        }
        if ($change != $expected) {
            throw new ApprovalSecureError;
        }
        $this->check($change);
    }

    private function hasHistory(string $result): bool
    {
        return $this->command->historyExists($result, $this->requester);
    }
}
