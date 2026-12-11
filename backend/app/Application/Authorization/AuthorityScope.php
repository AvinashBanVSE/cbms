<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Security\SecurityAccounts;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolves current business boundaries and explicit user scope independently of positive grants. */
final class AuthorityScope
{
    public function resolve(CanonicalIdentifier $id): RoleOwner
    {
        $kind = DB::table('business_entities')->where('id', $id->value)->where('state', 'Active')->sharedLock()->value('kind');
        if (is_string($kind)) {
            return new RoleOwner($kind, $id);
        }
        if (DB::table('main_portal_identity as portal')
            ->join('installation_controls as control', 'control.target_id', '=', 'portal.target_id')
            ->where('portal.id', $id->value)->where('control.state', 'installed')->sharedLock()->first(['portal.id']) !== null) {
            return new RoleOwner('main', $id);
        }

        throw new InvalidArgumentException('Authorization target unavailable.');
    }

    public function accountContext(CanonicalIdentifier $account): RoleOwner
    {
        $binding = SecurityAccounts::binding($account->value);
        $owner = $this->resolve(CanonicalIdentifier::fromString($binding['business']));
        if ($owner->type !== ($binding['kind'] === 'customer' ? 'organization' : $binding['kind'])) {
            throw new InvalidArgumentException('Authorization target unavailable.');
        }

        return $owner;
    }

    public function isDirectChild(RoleOwner $parent, RoleOwner $target): bool
    {
        return $parent->type === 'organization'
            && in_array($target->type, ['distributor', 'shop'], true)
            && DB::table('business_entities')->where('id', $target->id->value)
                ->where('parent_organization_id', $parent->id->value)->sharedLock()->first(['id']) !== null;
    }

    public function associated(CanonicalIdentifier $account, RoleOwner $unit): bool
    {
        return DB::table('user_business_associations')->where('user_id', $account->value)
            ->where('unit_id', $unit->id->value)->whereNull('ended_at')->whereNull('suspended_at')->sharedLock()->first(['id']) !== null;
    }

    public function available(RoleOwner $context, RoleOwner $target): bool
    {
        if ($context->id->value === $target->id->value || $context->type === 'main' || $this->isDirectChild($context, $target)) {
            return true;
        }
        if ($context->type !== 'provider') {
            return false;
        }

        $organization = match ($target->type) {
            'organization' => $target->id->value,
            'distributor', 'shop' => DB::table('business_entities')->where('id', $target->id->value)->sharedLock()->value('parent_organization_id'),
            default => null,
        };

        return is_string($organization) && DB::table('service_provider_relationships')->where('organization_id', $organization)
            ->where('provider_kind', 'sub')->where('sub_portal_id', $context->id->value)
            ->sharedLock()->first(['organization_id']) !== null;
    }

    public function assigned(CanonicalIdentifier $account, RoleOwner $context, RoleOwner $target): bool
    {
        $mappings = DB::table('authorization_scope_mappings')->where('account_id', $account->value)
            ->where('context_id', $context->id->value)->where('target_id', $target->id->value)
            ->whereIn('selector', ['Self', 'Selected', 'Snapshot'])->whereNull('ended_at')->sharedLock()->get(['excluded']);
        if ($mappings->contains('excluded', true)) {
            return false;
        }

        $child = $this->isDirectChild($context, $target);
        $initialScope = ($child || $context->id->value === $target->id->value)
            && $this->initialOrganizationScope($account, $context);

        return ($initialScope || $mappings->isNotEmpty()) && (! $child || $this->associated($account, $target));
    }

    public function initialOrganizationScope(CanonicalIdentifier $account, RoleOwner $organization): bool
    {
        return $organization->type === 'organization' && DB::table('authorization_scope_mappings as scope')
            ->join('authorization_role_assignments as assignment', 'assignment.id', '=', 'scope.initial_assignment_id')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->join('authorization_role_versions as initial', function (JoinClause $join): void {
                $join->on('initial.role_id', '=', 'role.id')->where('initial.version', 1);
            })
            ->join('authorization_initial_profiles as profile', 'profile.template_id', '=', 'initial.template_id')
            ->where('profile.entity_kind', 'organization')->where('role.owner_kind', 'organization')
            ->where('role.owner_id', $organization->id->value)
            ->where('scope.account_id', $account->value)->where('assignment.account_id', $account->value)
            ->where('scope.context_id', $organization->id->value)->where('scope.selector', 'Dynamic')
            ->whereNull('scope.ended_at')->sharedLock()->first(['scope.id']) !== null;
    }

    /** @return list<string> All current unit associations or independently assigned unit scope. */
    public function affectedUnits(CanonicalIdentifier $account, RoleOwner $organization): array
    {
        /** @var list<string> $ids */
        $ids = DB::table('business_entities')->where('parent_organization_id', $organization->id->value)->where('state', 'Active')
            ->where(function (Builder $query) use ($account, $organization): void {
                if (! $this->initialOrganizationScope($account, $organization)) {
                    $query->whereIn('id', DB::table('user_business_associations')->select('unit_id')->where('user_id', $account->value)->whereNull('ended_at'))
                        ->orWhereIn('id', DB::table('authorization_scope_mappings')->select('target_id')
                            ->where('account_id', $account->value)->where('context_id', $organization->id->value)->whereNull('ended_at'));
                }
            })->orderBy('id')->sharedLock()->pluck('id')->all();

        return $ids;
    }
}
