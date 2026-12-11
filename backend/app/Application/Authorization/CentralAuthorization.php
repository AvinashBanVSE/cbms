<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Execution\OperationRegistry;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Computes current positive authorization inside the owning operation transaction.
 * A result never constitutes approval, proof of a safe write, clearance, entitlement or serving readiness.
 */
final class CentralAuthorization
{
    private const PROVISIONING = [
        'provider' => 'sub_portals.provision',
        'organization' => 'organizations.provision',
        'distributor' => 'distributors.provision',
        'shop' => 'shops.provision',
    ];

    public function __construct(
        private readonly OperationRegistry $operations,
        private readonly AuthorizationCatalogue $catalogue,
        private readonly AuthorityScope $scopes,
        private readonly SessionLedger $sessions,
        private readonly StructuralRecordValidator $records = new StructuralRecordValidator,
    ) {}

    /**
     * Evaluate the exact business target of an owning operation. Domain-owned records are resolved
     * by the owning operation before use. Selectively bound operations have a dedicated entry path.
     */
    public function business(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $target,
    ): ?ProtectedRoleIdentity {
        [$working, $root] = $this->actor($actor, $session, $secret);
        if (in_array($operation, [...self::PROVISIONING, 'accounts.lifecycle', 'session_policy.configure'], true)) {
            $this->reject();
        }
        $business = $this->scopes->resolve($target);
        $permission = $this->permission($operation, $business, $working, $root, null);
        $this->assertPositive($actor->account, $working, $business, $permission, $root);

        return $root;
    }

    /** Account-wide lifecycle authorization uses the same complete scope as session administration. */
    public function accountLifecycle(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $account,
    ): ?ProtectedRoleIdentity {
        return $this->accountAuthority($actor, $session, $secret, 'accounts.lifecycle', $account, null);
    }

    /** Validate exact first provisioning inside the creation transaction, before commit. */
    public function provisioning(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CreationPlan $plan,
        CanonicalIdentifier $account,
    ): ?ProtectedRoleIdentity {
        [$working, $root] = $this->actor($actor, $session, $secret, 'provisioning');
        $draft = $this->records->business($plan->business, $account);
        if ($draft->kind !== $plan->kind || $draft->parent?->value !== $plan->parent?->value
            || $draft->version !== 1 || $draft->state->value !== 'Draft'
            || ($plan->reuseAccount !== null && $plan->reuseAccount->value !== $account->value)
            || SecurityAccounts::lock($account)->state !== ($plan->reuseAccount === null ? 'Pending Verification' : 'Active')) {
            $this->reject();
        }

        $parent = $plan->parent === null ? null : $this->scopes->resolve($plan->parent);
        $eligible = match ($working->type) {
            'main' => true,
            'provider' => $plan->kind->value === 'organization'
                && $this->scopes->available($working, new RoleOwner('organization', $plan->business)),
            'organization' => $plan->kind->isUnit() && $parent?->id->value === $working->id->value,
            default => false,
        };
        if (! $eligible) {
            $this->reject();
        }
        $permission = $this->permission(self::PROVISIONING[$plan->kind->value], $working, $working, $root, null);
        $this->assertPositive($actor->account, $working, $working, $permission, $root);

        return $root;
    }

    /**
     * Exact bounded administrative selection. No session of any other account can match a supplied ID.
     * Qualified history, fresh operation proof and outcome writers are independent owning prerequisites.
     *
     * @param  list<CanonicalIdentifier>  $selection
     */
    public function sessionRecords(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $account,
        array $selection,
    ): ?ProtectedRoleIdentity {
        if ($selection === [] || ! in_array($operation, ['sessions.view_other', 'sessions.revoke_other', 'sessions.bulk_revoke'], true)
            || $actor->account->value === $account->value) {
            $this->reject();
        }
        $ids = array_map(static fn (CanonicalIdentifier $id): string => $id->value, $selection);
        if (count($ids) !== count(array_unique($ids))) {
            $this->reject();
        }

        $root = $this->accountAuthority($actor, $session, $secret, $operation, $account, 'session');
        $target = $this->scopes->accountContext($account);
        $records = DB::table('normal_sessions as session')->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->whereIn('session.id', $ids)->where('identity.user_id', $account->value)->where('identity.business_id', $target->id->value)
            ->where('identity.context_kind', $target->type === 'organization' ? 'customer' : $target->type)
            ->orderBy('session.id')->sharedLock()->get(['session.id']);
        if ($records->count() !== count($ids)) {
            $this->reject();
        }

        return $root;
    }

    /**
     * An owning grant writer must independently authorize the grant operation, affected recipients,
     * lockout and approval. This check fences each Permission to the actor's distinct management ceiling.
     *
     * @param  list<string>  $permissionIds
     */
    public function grantCeiling(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $target,
        array $permissionIds,
    ): void {
        [$working, $root] = $this->actor($actor, $session, $secret);
        $business = $this->scopes->resolve($target);
        foreach ($this->catalogue->validateSelection($permissionIds, $business->type, requireUnfrozen: true) as $id) {
            $key = DB::table('authorization_permissions')->where('id', $id)->value('operation_key');
            if (! is_string($key) || $this->operations->get($key, $this->contextKind($business))->authoritySource !== 'central-evaluator') {
                $this->reject();
            }
            $this->assertPositive($actor->account, $working, $business, CanonicalIdentifier::fromString($id), $root, 'manage');
        }
    }

    private function accountAuthority(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $account,
        ?string $family,
    ): ?ProtectedRoleIdentity {
        // Lock both ends before resolving current bindings or enumerating affected scope.
        $this->requireTransaction();
        DB::table('user_masters')->whereIn('id', [$actor->account->value, $account->value])->orderBy('id')->lockForUpdate()->get(['id']);
        [$working, $root] = $this->actor($actor, $session, $secret);
        $target = $this->scopes->accountContext($account);
        if (($root === null && $working->id->value !== $target->id->value)
            || ($operation !== 'sessions.view_other' && SecurityAccounts::isProtected($account->value))) {
            $this->reject();
        }
        $permission = $this->permission($operation, $target, $working, $root, $family);
        $this->assertPositive($actor->account, $working, $target, $permission, $root);
        if ($root === null && $target->type === 'organization') {
            if ($this->scopes->initialOrganizationScope($account, $target)
                && ! $this->scopes->initialOrganizationScope($actor->account, $working)) {
                $this->reject();
            }
            foreach ($this->scopes->affectedUnits($account, $target) as $unit) {
                $affected = $this->scopes->resolve(CanonicalIdentifier::fromString($unit));
                $this->assertPositive($actor->account, $working, $affected, $permission, null);
            }
        }

        return $root;
    }

    /** @return array{RoleOwner, ?ProtectedRoleIdentity} */
    private function actor(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret, string $purpose = 'operate'): array
    {
        $this->requireTransaction();
        if ($actor->actor->value !== $actor->account->value || $actor->purpose !== $purpose) {
            $this->reject();
        }
        $this->sessions->assertCurrent($actor->account, $session, $secret);
        $home = $this->scopes->accountContext($actor->account);
        $working = $this->scopes->resolve($actor->context);
        if ($actor->kind !== $this->contextKind($working)
            || ($working->id->value !== $home->id->value
                && (! $this->scopes->isDirectChild($home, $working) || ! $this->scopes->associated($actor->account, $working)))) {
            $this->reject();
        }

        return [$working, $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $actor->account) : null];
    }

    private function permission(string $key, RoleOwner $target, RoleOwner $working, ?ProtectedRoleIdentity $root, ?string $family): CanonicalIdentifier
    {
        $operation = $this->operations->get($key, $this->contextKind($target));
        if ($root === null) {
            $this->operations->get($key, $this->contextKind($working));
        }
        if ($operation->authoritySource !== 'central-evaluator' || $operation->recordFamily !== $family || $operation->requiredSettings !== []) {
            $this->reject();
        }

        return $this->catalogue->availableOperation($key, $target->type);
    }

    private function assertPositive(
        CanonicalIdentifier $account,
        RoleOwner $working,
        RoleOwner $target,
        CanonicalIdentifier $permission,
        ?ProtectedRoleIdentity $root,
        string $capability = 'use',
    ): void {
        if ($root !== null) {
            return;
        }
        if (! $this->scopes->available($working, $target)
            // Provider relationship permits purpose-specific provisioning, not Customer-internal access.
            || ($working->type === 'provider' && $working->id->value !== $target->id->value)
            || ! $this->scopes->assigned($account, $working, $target)) {
            $this->reject();
        }
        if (DB::table('authorization_direct_grants')->where('account_id', $account->value)->where('context_id', $working->id->value)
            ->where('permission_id', $permission->value)->where('capability', $capability)
            ->whereNull('ended_at')->sharedLock()->first(['id']) !== null) {
            return;
        }
        if ($capability === 'use' && DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->join('authorization_role_versions as definition', function (JoinClause $join): void {
                $join->on('definition.role_id', '=', 'role.id')->on('definition.version', '=', 'role.version');
            })
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $working->type)->where('role.owner_id', $working->id->value)->where('role.state', 'Active')
            ->whereJsonContains('definition.permission_ids', $permission->value)->sharedLock()->first(['assignment.id']) !== null) {
            return;
        }

        $this->reject();
    }

    private function contextKind(RoleOwner $owner): string
    {
        return in_array($owner->type, ['distributor', 'shop'], true) ? 'unit' : $owner->type;
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            $this->reject();
        }
    }

    private function reject(): never
    {
        throw new InvalidArgumentException('Authorization unavailable.');
    }
}
