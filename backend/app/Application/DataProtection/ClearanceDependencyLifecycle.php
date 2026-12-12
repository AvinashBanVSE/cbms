<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AuthorityEvidence;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Terminate affected grants in the owning dependency transaction and preserve exact causal evidence. */
final class ClearanceDependencyLifecycle
{
    public static function accountTerminated(CanonicalIdentifier $account, int $version, string $operation): void
    {
        AuthorityEvidence::requireTransaction();
        if (! DB::table('user_masters')->where('id', $account->value)->where('version', $version)
            ->where('lifecycle_operation_id', $operation)->where('state', 'Terminated')->sharedLock()->exists()) {
            throw new InvalidArgumentException('Clearance requires exact terminated Account evidence.');
        }
        self::terminate('Account terminated', $account->value, $version, $operation,
            static fn (Builder $query) => $query->where(fn (Builder $affected) => $affected
                ->where(fn (Builder $subject) => $subject->where('subject_kind', 'user')->where('subject_id', $account->value))
                ->orWhere('target_key', $account->value)));
    }

    public static function roleArchived(CanonicalIdentifier $role, int $version): void
    {
        AuthorityEvidence::requireTransaction();
        if (! DB::table('authorization_roles')->where('id', $role->value)->where('version', $version)
            ->where('state', 'Archived')->sharedLock()->exists()) {
            throw new InvalidArgumentException('Clearance requires exact archived Role evidence.');
        }
        self::terminate('Role archived', $role->value, $version, $role->value,
            static fn (Builder $query) => $query->where('subject_kind', 'role')->where('subject_id', $role->value));
    }

    /** @param callable(Builder): Builder $affected */
    private static function terminate(string $cause, string $identity, int $version, string $operation, callable $affected): void
    {
        AdministrativeLockout::serializeChange();
        /** @var list<object{id: string, version: int, ends_at: string|null}> $grants */
        $grants = $affected(DB::table('sensitive_clearance_grants')->whereIn('state', ['Active', 'Suspended']))
            ->orderBy('id')->lockForUpdate()->get(['id', 'version', 'ends_at'])->all();
        foreach ($grants as $grant) {
            $prior = DB::table('sensitive_clearance_history')->where('grant_id', $grant->id)
                ->where('version', $grant->version)->value('snapshot');
            $snapshot = is_string($prior) ? json_decode($prior, true, flags: JSON_THROW_ON_ERROR) : null;
            if (! is_array($snapshot)) {
                throw new InvalidArgumentException('Clearance dependency transition requires prior evidence.');
            }
            $expired = $grant->ends_at !== null && new DateTimeImmutable($grant->ends_at) <= new DateTimeImmutable;
            $state = $expired ? 'Expired' : 'Terminated';
            $reason = $expired ? 'Clearance end time reached' : $cause;
            $next = $grant->version + 1;
            DB::table('sensitive_clearance_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'grant_id' => $grant->id, 'version' => $next,
                'event' => $state, 'actor_id' => null, 'reason' => $reason, 'recorded_at' => now(),
                'snapshot' => json_encode([...$snapshot, 'state' => $state, 'reason' => $reason,
                    'version' => $next, 'system_cause' => ['identity' => $identity, 'version' => $version, 'operation' => $operation]],
                    JSON_THROW_ON_ERROR),
            ]);
            DB::table('sensitive_clearance_grants')->where('id', $grant->id)->update([
                'state' => $state, 'version' => $next, 'updated_at' => now(),
            ]);
        }
    }
}
