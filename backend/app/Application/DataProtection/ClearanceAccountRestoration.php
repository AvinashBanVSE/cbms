<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Records independent Clearance Review against exact Account lifecycle evidence. */
final class ClearanceAccountRestoration
{
    public function review(RoleOwner $owner, CanonicalIdentifier $grant, int $version, CanonicalIdentifier $account,
        CanonicalIdentifier $reviewer, string $reason, DataProtectionChangeAuthority $authority): void
    {
        DB::transaction(function () use ($owner, $grant, $version, $account, $reviewer, $reason, $authority): void {
            SecurityChangeFence::acquire();
            /** @var object{subject_kind: string, subject_id: string, created_at: string, resource_key: string, target_key: string}|null $source */
            $source = DB::table('sensitive_clearance_grants')->where('id', $grant->value)->where('version', $version)
                ->where('governing_id', $owner->id->value)->where('governing_type', $owner->type)->where('state', 'Active')
                ->where('starts_at', '<=', now())->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->lockForUpdate()->first(['subject_kind', 'subject_id', 'created_at', 'resource_key', 'target_key']);
            if ($source === null || trim($reason) === '' || $account->value === $reviewer->value
                || ! DB::table('user_masters')->where('id', $account->value)->where('state', 'Active')->sharedLock()->exists()) {
                throw new InvalidArgumentException('Clearance Account review is unavailable.');
            }
            $scope = new AuthorityScope;
            $beneficiary = self::beneficiary($source->subject_kind, $source->subject_id, $account->value, $owner);
            $target = match ($source->resource_key) {
                'normal_sessions' => ClearanceTarget::sessionAccount($owner, $source->target_key)->value === $account->value,
                'session_security_history' => ClearanceTarget::sessionHistory($owner, $source->target_key)->value === $account->value,
                default => false,
            };
            if ($scope->accountContext($account)->id->value !== $owner->id->value || (! $beneficiary && ! $target)) {
                throw new InvalidArgumentException('Clearance Account review target is ineligible.');
            }
            $restriction = self::restriction($account->value, $source->created_at);
            if ($restriction === null) {
                throw new InvalidArgumentException('No affected Clearance Account restriction exists.');
            }
            $restoration = DB::table('user_account_history')->where('user_id', $account->value)->where('next_state', 'Active')
                ->where('version', '>', $restriction->version)->orderByDesc('version')->sharedLock()->value('operation_id');
            if (! is_string($restoration)) {
                throw new InvalidArgumentException('Exact Account restoration evidence is unavailable.');
            }

            $authority->authorize(new DataProtectionChange('clearances.review', $owner, $grant, [], [$grant->value],
                [$account->value], $reviewer, $reason));
            DB::table('clearance_account_restoration_reviews')->insertOrIgnore([
                'grant_id' => $grant->value, 'grant_version' => $version, 'account_id' => $account->value,
                'restriction_id' => $restriction->operation_id, 'restoration_id' => $restoration,
                'reviewer_id' => $reviewer->value, 'reason' => $reason, 'reviewed_at' => now(),
            ]);
        }, 3);
    }

    public static function allows(string $grant, int $version, string $account, string $createdAt): bool
    {
        $restriction = self::restriction($account, $createdAt);

        return $restriction === null || DB::table('clearance_account_restoration_reviews')->where('grant_id', $grant)
            ->where('grant_version', $version)->where('account_id', $account)->where('restriction_id', $restriction->operation_id)
            ->sharedLock()->exists();
    }

    /** @return object{operation_id: string, version: int}|null */
    private static function restriction(string $account, string $createdAt): ?object
    {
        /** @var object{operation_id: string, version: int}|null $record */
        $record = DB::table('user_account_history')->where('user_id', $account)
            ->whereIn('next_state', ['Locked', 'Suspended', 'Deactivated'])->where('effective_at', '>=', $createdAt)
            ->orderByDesc('version')->sharedLock()->first(['operation_id', 'version']);

        return $record;
    }

    private static function beneficiary(string $kind, string $subject, string $account, RoleOwner $owner): bool
    {
        if ($kind === 'user') {
            return $subject === $account;
        }

        return DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.role_id', $subject)->where('assignment.account_id', $account)->whereNull('assignment.ended_at')
            ->where('role.owner_id', $owner->id->value)->where('role.owner_kind', $owner->type)->where('role.state', 'Active')
            ->sharedLock()->exists();
    }
}
