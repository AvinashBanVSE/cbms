<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Current independent source only. Delegation IDs and protected identity never enter this lookup. */
final readonly class IndependentGrant
{
    public function __construct(private AuthorityScope $scopes = new AuthorityScope) {}

    public function inScope(CanonicalIdentifier $account, RoleOwner $working, RoleOwner $target): bool
    {
        return $this->scopes->available($working, $target)
            && ($working->type !== 'provider' || $working->id->value === $target->id->value)
            && $this->scopes->assigned($account, $working, $target);
    }

    public function source(
        CanonicalIdentifier $account,
        RoleOwner $working,
        CanonicalIdentifier $permission,
        string $capability = 'use',
        ?string $exactSource = null,
    ): ?string {
        $direct = DB::table('authorization_direct_grants')->where('account_id', $account->value)->where('context_id', $working->id->value)
            ->where('permission_id', $permission->value)->where('capability', $capability)->whereNull('ended_at');
        if ($exactSource !== null) {
            $direct->where('id', $exactSource);
        }
        $id = $direct->orderBy('id')->sharedLock()->value('id');
        if (is_string($id) || $capability !== 'use') {
            return is_string($id) ? $id : null;
        }
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->join('authorization_role_versions as definition', function (JoinClause $join): void {
                $join->on('definition.role_id', '=', 'role.id')->on('definition.version', '=', 'role.version');
            })
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $working->type)->where('role.owner_id', $working->id->value)->where('role.state', 'Active')
            ->whereJsonContains('definition.permission_ids', $permission->value);
        if ($exactSource !== null) {
            $roles->where('assignment.id', $exactSource);
        }
        $id = $roles->orderBy('assignment.id')->sharedLock()->value('assignment.id');

        return is_string($id) ? $id : null;
    }
}
