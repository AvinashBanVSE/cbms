<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleOwner;
use App\Shared\DataGovernance\ClearanceLifecycle;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Non-serving governed grant writer. The owning operation must supply current authority and approval checks. */
final class SensitiveClearanceGovernance
{
    public function __construct(private readonly DataElementRegistry $elements) {}

    /**
     * @throws JsonException
     */
    public function grant(
        RoleOwner $governing,
        SensitiveClearanceGrant $grant,
        CanonicalIdentifier $actor,
        string $reason,
        RoleChangeAuthority $authority,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($governing, $grant, $actor, $reason, $authority): CanonicalIdentifier {
            $this->requireTransaction();
            AdministrativeLockout::serializeChange();
            if ($grant->state !== 'Active' || $reason === '' || trim($reason) !== $reason) {
                throw new InvalidArgumentException('Clearance grant request is invalid.');
            }
            if ($this->elements->get($grant->resource, $grant->field)->nonDisclosable) {
                throw new InvalidArgumentException('Non-disclosable security material cannot receive Clearance.');
            }
            $accounts = $this->beneficiaries($governing, $grant, $actor);
            $snapshot = $this->snapshot($grant, $governing, $reason);
            $authority->assertCurrent('clearances.grant', $governing, CanonicalIdentifier::fromString($grant->id), [],
                [$this->encode($snapshot)], $accounts);

            DB::table('sensitive_clearance_grants')->insert([
                'id' => $grant->id,
                'governing_type' => $governing->type,
                'governing_id' => $governing->id->value,
                'subject_kind' => $grant->subjectKind,
                'subject_id' => $grant->subject,
                'business_id' => $grant->business,
                'resource_key' => $grant->resource,
                'operation_key' => $grant->operation,
                'field_key' => $grant->field,
                'target_key' => $grant->target,
                'state' => 'Active',
                'starts_at' => $grant->startsAt,
                'ends_at' => $grant->endsAt,
                'version' => 1,
                'issuer_id' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->history($grant->id, 1, 'Granted', $actor, $reason, $snapshot);
            if ($grant->subjectKind === 'role') {
                $roleVersion = DB::table('authorization_roles')->where('id', $grant->subject)->value('version');
                if (! is_int($roleVersion) && ! (is_string($roleVersion) && ctype_digit($roleVersion))) {
                    throw new InvalidArgumentException('Clearance Role is unavailable.');
                }
                $roleVersion = (int) $roleVersion;
                $currentGrant = ClearanceRoleReviews::activeGrants($grant->subject);
                /** @var list<string> $assignments */
                $assignments = DB::table('authorization_role_assignments')->where('role_id', $grant->subject)
                    ->whereNull('ended_at')->orderBy('id')->lockForUpdate()->pluck('id')->all();
                foreach ($assignments as $assignment) {
                    ClearanceRoleReviews::record($grant->subject, $assignment, $roleVersion, $currentGrant);
                }
            }

            return CanonicalIdentifier::fromString($grant->id);
        }, 3);
    }

    /** Versioned lifecycle change; restoration readiness and dependency termination are checked by the owner guard. */
    public function transition(
        RoleOwner $governing,
        CanonicalIdentifier $grantId,
        int $expectedVersion,
        string $next,
        CanonicalIdentifier $actor,
        string $reason,
        RoleChangeAuthority $authority,
    ): int {
        return DB::transaction(function () use ($governing, $grantId, $expectedVersion, $next, $actor, $reason, $authority): int {
            $this->requireTransaction();
            AdministrativeLockout::serializeChange();
            $result = DB::table('sensitive_clearance_grants')->where('id', $grantId->value)
                ->where('governing_type', $governing->type)->where('governing_id', $governing->id->value)
                ->lockForUpdate()->first();
            /** @var object{version: int, state: string, ends_at: string|null, subject_kind: string,
             * subject_id: string, governing_type: string, governing_id: string, business_id: string,
             * resource_key: string, operation_key: string, field_key: string, target_key: string,
             * starts_at: string}|null $row
             */
            $row = $result;
            if ($row === null || $row->version !== $expectedVersion || $reason === '' || trim($reason) !== $reason) {
                throw new InvalidArgumentException('Clearance grant is unavailable or stale.');
            }
            $accounts = $this->rowBeneficiaries($row, $actor);
            $before = $this->rowSnapshot($row);
            $after = [...$before, 'state' => $next, 'version' => $expectedVersion + 1];
            $operation = match ($next) {
                'Suspended' => 'clearances.suspend',
                'Active' => 'clearances.restore',
                'Revoked' => 'clearances.revoke',
                'Expired', 'Terminated' => null,
                default => throw new InvalidArgumentException('Invalid clearance state.'),
            };
            if ($operation !== null) {
                $authority->assertCurrent($operation, $governing, $grantId, [$this->encode($before)],
                    [$this->encode($after)], $accounts);
            }
            $now = new DateTimeImmutable;
            ClearanceLifecycle::transition($row->state, $next, $operation !== null,
                atEndTime: $row->ends_at !== null && new DateTimeImmutable($row->ends_at) <= $now,
                restorationReady: $next === 'Active',
                dependencyEnded: $next === 'Terminated' && $this->dependencyEnded($row));

            $event = match ($next) {
                'Active' => 'Restored', 'Suspended' => 'Suspended', 'Expired' => 'Expired',
                'Revoked' => 'Revoked', 'Terminated' => 'Terminated',
            };
            $snapshot = [...$after, 'reason' => $reason];
            $this->history($grantId->value, $expectedVersion + 1, $event, $actor, $reason, $snapshot);
            DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->update([
                'state' => $next, 'version' => $expectedVersion + 1, 'updated_at' => now(),
            ]);

            return $expectedVersion + 1;
        }, 3);
    }

    /** @return list<string> */
    private function beneficiaries(RoleOwner $owner, SensitiveClearanceGrant $grant, CanonicalIdentifier $actor): array
    {
        if ($grant->subjectKind === 'user') {
            $user = DB::table('user_masters')->where('id', $grant->subject)->lockForUpdate()->first(['id', 'state']);
            if ($user === null || $user->state === 'Terminated' || $actor->value === $grant->subject
                || DB::table('protected_root_identity')->where('account_id', $grant->subject)->exists()) {
                throw new InvalidArgumentException('Clearance beneficiary is ineligible.');
            }

            return [$grant->subject];
        }

        $role = DB::table('authorization_roles')->where('id', $grant->subject)->lockForUpdate()->first();
        if ($role === null || $role->owner_kind !== $owner->type || $role->owner_id !== $owner->id->value
            || $role->state !== 'Active' || DB::table('protected_root_identity')->where('role_id', $grant->subject)->exists()) {
            throw new InvalidArgumentException('Clearance Role beneficiary is ineligible.');
        }
        /** @var list<string> $accounts */
        $accounts = DB::table('authorization_role_assignments as assignment')
            ->join('user_masters as user', 'user.id', '=', 'assignment.account_id')
            ->where('assignment.role_id', $grant->subject)->whereNull('assignment.ended_at')
            ->where('user.state', 'Active')->orderBy('user.id')->lockForUpdate()->pluck('user.id')->all();
        if (in_array($actor->value, $accounts, true) || DB::table('protected_root_identity')->whereIn('account_id', $accounts)->exists()) {
            throw new InvalidArgumentException('Clearance grant would amplify the actor or protected account.');
        }

        return $accounts;
    }

    /** @param object{subject_kind: string, subject_id: string, governing_type: string, governing_id: string} $grant
     * @return list<string>
     */
    private function rowBeneficiaries(object $grant, CanonicalIdentifier $actor): array
    {
        if ($grant->subject_kind === 'user') {
            $user = DB::table('user_masters')->where('id', $grant->subject_id)->lockForUpdate()->first(['id', 'state']);
            if ($user === null || $user->state === 'Terminated' || $actor->value === $grant->subject_id
                || DB::table('protected_root_identity')->where('account_id', $grant->subject_id)->exists()) {
                throw new InvalidArgumentException('Clearance beneficiary is ineligible.');
            }

            return [$grant->subject_id];
        }

        $role = DB::table('authorization_roles')->where('id', $grant->subject_id)
            ->where('owner_kind', $grant->governing_type)->where('owner_id', $grant->governing_id)
            ->where('state', 'Active')->lockForUpdate()->first(['id']);
        if ($role === null || DB::table('protected_root_identity')->where('role_id', $grant->subject_id)->exists()) {
            throw new InvalidArgumentException('Clearance Role beneficiary is ineligible.');
        }
        /** @var list<string> $accounts */
        $accounts = DB::table('authorization_role_assignments as assignment')
            ->join('user_masters as user', 'user.id', '=', 'assignment.account_id')
            ->where('assignment.role_id', $grant->subject_id)->whereNull('assignment.ended_at')
            ->where('user.state', 'Active')->orderBy('user.id')->lockForUpdate()->pluck('user.id')->all();
        if (in_array($actor->value, $accounts, true) || DB::table('protected_root_identity')->whereIn('account_id', $accounts)->exists()) {
            throw new InvalidArgumentException('Clearance grant would amplify the actor or protected account.');
        }

        return $accounts;
    }

    /** @param object{subject_kind: string, subject_id: string} $grant */
    private function dependencyEnded(object $grant): bool
    {
        // A dependency adapter must prove current terminal loss; missing owner facts fail closed.
        return DB::table('user_masters')->where('id', $grant->subject_id)->where('state', 'Terminated')->exists()
            || ($grant->subject_kind === 'role' && DB::table('authorization_roles')->where('id', $grant->subject_id)
                ->where('state', 'Archived')->exists());
    }

    /**
     * @param object{governing_type: string, governing_id: string, subject_kind: string, subject_id: string,
     * business_id: string, resource_key: string, operation_key: string, field_key: string, target_key: string,
     * state: string, starts_at: string, ends_at: string|null, version: int} $row
     * @return array<string, string|int>
     */
    private function rowSnapshot(object $row): array
    {
        return ['governing_type' => $row->governing_type, 'governing_id' => $row->governing_id,
            'subject_kind' => $row->subject_kind, 'subject_id' => $row->subject_id,
            'business_id' => $row->business_id, 'resource_key' => $row->resource_key,
            'operation_key' => $row->operation_key, 'field_key' => $row->field_key, 'target_key' => $row->target_key,
            'state' => $row->state, 'starts_at' => (string) $row->starts_at,
            'ends_at' => $row->ends_at === null ? '' : (string) $row->ends_at, 'version' => (int) $row->version];
    }

    /** @return array<string, string|int> */
    private function snapshot(SensitiveClearanceGrant $grant, RoleOwner $owner, string $reason): array
    {
        return ['governing_type' => $owner->type, 'governing_id' => $owner->id->value,
            'subject_kind' => $grant->subjectKind, 'subject_id' => $grant->subject,
            'business_id' => $grant->business, 'resource_key' => $grant->resource,
            'operation_key' => $grant->operation, 'field_key' => $grant->field, 'target_key' => $grant->target,
            'state' => $grant->state, 'starts_at' => $grant->startsAt->format(DATE_ATOM),
            'ends_at' => $grant->endsAt?->format(DATE_ATOM) ?? '', 'version' => 1, 'reason' => $reason];
    }

    /** @param array<string, string|int> $snapshot
     * @throws JsonException
     */
    private function history(string $grant, int $version, string $event, CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('sensitive_clearance_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'grant_id' => $grant, 'version' => $version,
            'event' => $event, 'actor_id' => $actor->value, 'reason' => $reason,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string, string|int> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Clearance record cannot be encoded.', previous: $exception);
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Clearance operation requires its owning transaction.');
        }
    }
}
