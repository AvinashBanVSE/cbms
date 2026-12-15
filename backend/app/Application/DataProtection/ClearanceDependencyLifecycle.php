<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityEvidence;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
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
                ->orWhere(fn (Builder $records) => $records->where('resource_key', 'normal_sessions')
                    ->where(fn (Builder $targets) => $targets->where('target_key', $account->value)
                        ->orWhereIn('target_key', DB::table('normal_sessions as session')
                            ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
                            ->where('identity.user_id', $account->value)->selectRaw('session.id::text'))))));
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

    public static function businessClosed(CanonicalIdentifier $business, int $version, string $operation): void
    {
        AuthorityEvidence::requireTransaction();
        if (! DB::table('business_entities')->where('id', $business->value)->where('version', $version)
            ->where('lifecycle_operation_id', $operation)->where('state', 'Closed')->sharedLock()->exists()) {
            throw new InvalidArgumentException('Clearance requires exact Closed Business evidence.');
        }
        self::terminate('Business closed', $business->value, $version, $operation,
            static fn (Builder $query) => $query->where(fn (Builder $affected) => $affected
                ->where('governing_id', $business->value)->orWhere('business_id', $business->value)
                ->orWhere('target_key', $business->value)));
    }

    /** Materialize elapsed grants in bounded batches while current reads already enforce end time. */
    public static function reconcileExpiry(int $limit): int
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('Invalid Clearance expiry batch size.');
        }

        return DB::transaction(fn (): int => self::terminate('Clearance end time reached', '', 0, 'clock',
            static fn (Builder $query) => $query->whereRaw('ends_at <= clock_timestamp()')->limit($limit)), 3);
    }

    /** @param callable(Builder): Builder $affected */
    private static function terminate(string $cause, string $identity, int $version, string $operation, callable $affected): int
    {
        SecurityChangeFence::acquire();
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
            if ($operation === 'clock' && ! $expired) {
                throw new InvalidArgumentException('Clearance expiry requires a reached end time.');
            }
            $state = $expired ? 'Expired' : 'Terminated';
            $reason = $expired ? 'Clearance end time reached' : $cause;
            $next = $grant->version + 1;
            DB::table('sensitive_clearance_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'grant_id' => $grant->id, 'version' => $next,
                'event' => $state, 'actor_id' => null, 'reason' => $reason, 'recorded_at' => now(),
                'snapshot' => json_encode([...$snapshot, 'state' => $state, 'reason' => $reason,
                    'version' => $next, 'system_cause' => ['identity' => $expired ? $grant->id : $identity,
                        'version' => $expired ? $grant->version : $version, 'operation' => $expired ? 'clock' : $operation]],
                    JSON_THROW_ON_ERROR),
            ]);
            DB::table('sensitive_clearance_grants')->where('id', $grant->id)->update([
                'state' => $state, 'version' => $next, 'updated_at' => now(),
            ]);
        }

        return count($grants);
    }
}
