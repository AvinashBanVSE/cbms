<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Binds Role-derived Clearance to an assignment and exact reviewed Role version. */
final class ClearanceRoleReviews
{
    /** @return list<object{id: string, version: int}> */
    public static function activeGrants(string $role): array
    {
        /** @var list<object{id: string, version: int}> $grants */
        $grants = DB::table('sensitive_clearance_grants')->where('subject_kind', 'role')->where('subject_id', $role)
            ->where('state', 'Active')->where(function (Builder $query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })->orderBy('id')->get(['id', 'version'])->all();

        return $grants;
    }

    /** @param list<object{id: string, version: int}> $grants */
    public static function record(string $role, string $assignment, int $roleVersion, array $grants): void
    {
        foreach ($grants as $grant) {
            DB::table('sensitive_clearance_role_reviews')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'grant_id' => $grant->id,
                'role_id' => $role, 'assignment_id' => $assignment, 'role_version' => $roleVersion,
                'grant_version' => $grant->version, 'reviewed_at' => now(),
            ]);
        }
    }

    /** Re-activation never revives Role-derived Clearance without a fresh durable review. */
    public static function reviewReactivation(
        RoleOwner $owner,
        CanonicalIdentifier $role,
        int $nextRoleVersion,
        RoleChangeAuthority $authority,
    ): void {
        $grants = self::activeGrants($role->value);
        if ($grants === []) {
            return;
        }
        /** @var list<object{id: string, account_id: string}> $assignments */
        $assignments = DB::table('authorization_role_assignments')->where('role_id', $role->value)
            ->whereNull('ended_at')->orderBy('id')->lockForUpdate()->get(['id', 'account_id'])->all();
        $accounts = array_map(static fn (object $assignment): string => $assignment->account_id, $assignments);
        if (! $authority instanceof DataProtectionChangeAuthority) {
            throw new \InvalidArgumentException('Role clearance restoration requires its independent authority.');
        }
        $authority->authorize(new DataProtectionChange('clearances.restore', $owner, $role, [], array_map(
            static fn (object $grant): string => $grant->id, $grants), $accounts));
        foreach ($assignments as $assignment) {
            self::record($role->value, $assignment->id, $nextRoleVersion, $grants);
        }
    }
}
