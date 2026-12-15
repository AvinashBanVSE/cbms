<?php

declare(strict_types=1);

namespace App\Application\Authorization;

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
use App\Application\DataProtection\AuthenticatedDataProtectionChange;
use App\Application\DataProtection\ClearanceManagementCeilings;
use App\Application\DataProtection\DataProtectionChange;
use App\Application\DataProtection\DataProtectionChangeAuthority;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** One authenticated transaction. Never register this stateful binding as a container singleton. */
final class RoleApprovalOperation implements ApprovalOperationContract, DataProtectionChangeAuthority, ReviewerAuthorityBinding, RoleChangeAuthority
{
    use GovernanceBinding;

    private readonly RoleOwner $working;

    private readonly RoleTemplates $templates;

    private readonly int $transaction;

    private bool $writing = false;

    /** @var list<array{operation:string,record:string,delegation:?string}> */
    private array $changes = [];

    /** @var array<string,array{type:string,id:string,ceiling_id?:string}> */
    private array $clearanceSources = [];

    /** Version 2 freezes the exact Role-derived Clearance source versions in the command. */
    public function version(): int
    {
        return 2;
    }

    public function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly AuthorizationCatalogue $catalogue,
        private readonly AdministrativeLockout $lockout,
        private readonly RoleCommand $command,
        private readonly CanonicalIdentifier $requester,
        private readonly TrustedContext $actor,
        private readonly CanonicalIdentifier $session,
        #[SensitiveParameter] private readonly string $secret,
        private readonly ?string $requestId,
        SessionLedger $sessions,
        #[SensitiveParameter] SessionAdministrationProof $proof,
    ) {
        SecurityChangeFence::assertHeld();
        $this->authorization->assertAuthenticated($actor, $session, $secret);
        if (! $sessions->verifyCurrentFactors($actor->account, $session, $secret, $proof->password, $proof->mfaCode)) {
            throw new InvalidArgumentException('Role proof unavailable.');
        }
        $this->working = (new AuthorityScope)->resolve($actor->context);
        $this->transaction = $this->transactionId();
        $this->templates = new RoleTemplates($catalogue, $this);
    }

    public function conditionParameters(): array
    {
        $count = new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [
            ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL,
        ]);

        return ['affected_accounts' => $count, 'permission_count' => $count];
    }

    private function resolve(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        [$before, $after] = $this->command->selections($this->catalogue, $this->templates, false);
        $this->authorization->roleCandidate($account, $this->working, $this->command->owner, $this->identity(), $before, $after, $review);
        $beneficiaries = $this->command->beneficiaries();
        if ($review && ($account->value === $this->requester->value || in_array($account->value, $beneficiaries, true))) {
            throw new ApprovalSecureError;
        }
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $this->working->type)->where('role.owner_id', $this->working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        $context = ApprovalResolutionContext::fromVerifiedFacts($account->value, $this->working->type, $this->working->id->value,
            $this->identity(), $this->command->target(), $roles, $beneficiaries,
            ['affected_accounts' => count($beneficiaries), 'permission_count' => count(array_unique([...$before, ...$after]))],
            $this->working->type === 'main' && ProtectedRoleIdentity::current($this->working->id, $account) !== null, $this->working->id->value);
        $this->clearanceSources = [];
        if ($review) {
            $this->resolve($this->requester, false);
        } else {
            foreach ($this->command->clearanceChanges() as $change) {
                $this->checkClearance($change, $context);
            }
        }

        return $context;
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
        $this->command->selections($this->catalogue, $this->templates, true);
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        if (! DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->where('status', 'pending')->exists()) {
            throw new ApprovalSecureError;
        }
        $this->changes = [];
        $this->writing = true;
        try {
            $roles = new EntityRoles($this->catalogue, $this->templates, $this, $this->lockout, $this);
            $result = $this->command->apply($roles, $this->templates);
            $this->lockout->assertPreserved();
        } finally {
            $this->writing = false;
        }

        return new ExecutionOutcome($result, ['role_changes' => $this->changes, 'clearance_authority' => $this->clearanceSources,
            'owner' => $this->command->owner->id->value,
            'reason' => $this->command->reason, 'impact' => $context->facts, 'version' => $this->command->version,
            'command_hash' => hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))]);
    }

    /** The Role writer may request only the exact live expansion/restoration derived from this command. */
    public function authorize(DataProtectionChange $change): void
    {
        SecurityChangeFence::assertHeld();
        if (! $this->writing || ! in_array($change, $this->command->clearanceChanges())) {
            throw new ApprovalSecureError;
        }
        $this->checkClearance($change, $this->context(false));
    }

    private function checkClearance(DataProtectionChange $change, ApprovalResolutionContext $context): void
    {
        $this->clearanceSources[$change->operation] = AuthenticatedDataProtectionChange::candidate($this->authorization,
            new ClearanceManagementCeilings($this->authorization), FoundationDataElements::registry(),
            $this->requester, $this->working->id, $change);
        $nested = ApprovalResolutionContext::fromVerifiedFacts($this->requester->value, $context->accountContext,
            $context->businessContext, $change->operation, $change->record->value,
            $context->roleReferences, $change->affectedAccounts, ['affected_accounts' => count($change->affectedAccounts)],
            $this->working->type === 'main' && ProtectedRoleIdentity::current($this->working->id, $this->requester) !== null,
            $context->governingEntity);
        ApprovalPolicyStore::lockApplicability($nested->accountContext, $nested->businessContext, $nested->operation);
        if (! $nested->protectedOwner && (new ApprovalPolicyResolver)->resolve($nested,
            (new ApprovalPolicyStore)->currentForContext($nested), $this->conditionParameters())->required) {
            // A Role review is never substituted for an independent Clearance review.
            throw new ApprovalSecureError;
        }
    }

    /** Nested creation must independently satisfy its own Permission and applicable policy. */
    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void
    {
        SecurityChangeFence::assertHeld();
        if (! $this->writing || $owner != $this->command->owner) {
            throw new ApprovalSecureError;
        }
        $delegation = $this->authorization->roleChange($this->actor, $this->session, $this->secret, $operation, $owner, $before, $after);
        $context = $this->context(false);
        if ($operation !== $this->identity()) {
            if (! in_array($operation, ['roles.create', 'templates.create'], true)
                || ! in_array($this->identity(), ['roles.create_with_template', 'templates.from_role'], true)) {
                throw new ApprovalSecureError;
            }
            $nested = ApprovalResolutionContext::fromVerifiedFacts($context->actorReference, $context->accountContext,
                $context->businessContext, $operation, $owner->id->value, $context->roleReferences, [],
                ['affected_accounts' => 0, 'permission_count' => count($after)], $context->protectedOwner, $context->governingEntity);
            ApprovalPolicyStore::lockApplicability($nested->accountContext, $nested->businessContext, $operation);
            if (! $context->protectedOwner && (new ApprovalPolicyResolver)->resolve($nested,
                (new ApprovalPolicyStore)->currentForContext($nested), $this->conditionParameters())->required) {
                throw new ApprovalSecureError;
            }
        } else {
            [$prior, $requested] = $this->command->selections($this->catalogue, $this->templates, true);
            if (($this->command->record !== null && $this->command->record->value !== $record->value)
                || $prior !== $before || $requested !== $after || $context->beneficiaryReferences !== $affectedAccounts) {
                throw new ApprovalSecureError;
            }
        }
        $this->changes[] = ['operation' => $operation, 'record' => $record->value, 'delegation' => $delegation];
    }

    private function hasHistory(string $result): bool
    {
        return $this->command->historyExists($result);
    }
}
