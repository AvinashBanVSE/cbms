<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\ClearanceLifecycle;
use App\Shared\DataGovernance\ClearanceSelector;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Non-serving governed grant writer. The owning operation must supply current authority and approval checks. */
final class SensitiveClearanceGovernance
{
    public function __construct(private readonly DataElementRegistry $elements) {}

    /**
     * @param  list<string>  $selectedElements
     *
     * @throws JsonException
     */
    public function grant(
        RoleOwner $governing,
        SensitiveClearanceGrant $grant,
        CanonicalIdentifier $actor,
        string $reason,
        DataProtectionChangeAuthority $authority,
        ClearanceSelector $selector = ClearanceSelector::Selected,
        array $selectedElements = [],
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($governing, $grant, $actor, $reason, $authority, $selector, $selectedElements): CanonicalIdentifier {
            $this->requireTransaction();
            SecurityChangeFence::acquire();
            if ($grant->state !== 'Active' || $reason === '' || trim($reason) !== $reason) {
                throw new InvalidArgumentException('Clearance grant request is invalid.');
            }
            if ($this->elements->get($grant->resource, $grant->field)->nonDisclosable) {
                throw new InvalidArgumentException('Non-disclosable security material cannot receive Clearance.');
            }
            $accounts = $this->beneficiaries($governing, $grant, $actor);
            $snapshot = $this->snapshot($grant, $governing, $reason);
            $snapshot = [...$snapshot, ...$this->selection($selector, $grant->resource, $grant->operation, $grant->field, $selectedElements)];
            $authority->authorize(new DataProtectionChange('clearances.grant', $governing, CanonicalIdentifier::fromString($grant->id), [],
                [$this->encode($snapshot)], $accounts, $actor, $reason));
            if ($grant->subjectKind === 'role') {
                $authority->authorize(new DataProtectionChange('clearances.expand', $governing, CanonicalIdentifier::fromString($grant->id), [],
                    [$this->encode($snapshot)], $accounts, $actor, $reason));
            }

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
                'starts_at' => $grant->startsAt->format('Y-m-d\TH:i:s.uP'),
                'ends_at' => $grant->endsAt?->format('Y-m-d\TH:i:s.uP'),
                'version' => 1,
                'issuer_id' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->appendHistory($grant->id, 1, 'Granted', $actor, $reason, $snapshot);
            if ($grant->subjectKind === 'role') {
                $roleVersion = DB::table('authorization_roles')->where('id', $grant->subject)->value('version');
                if (! is_int($roleVersion) && ! (is_string($roleVersion) && ctype_digit($roleVersion))) {
                    throw new InvalidArgumentException('Clearance Role is unavailable.');
                }
                $roleVersion = (int) $roleVersion;
                $currentGrant = [(object) ['id' => $grant->id, 'version' => 1]];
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

    /**
     * Versioned boundary or validity change. Terminal grants are immutable and role beneficiaries are re-reviewed
     * against the incremented grant version before the modified source can contribute again.
     *
     * @param  array<string, string|DateTimeImmutable|null>  $changes
     */
    public function modify(
        RoleOwner $governing,
        CanonicalIdentifier $grantId,
        int $expectedVersion,
        array $changes,
        CanonicalIdentifier $actor,
        string $reason,
        DataProtectionChangeAuthority $authority,
    ): int {
        return DB::transaction(function () use ($governing, $grantId, $expectedVersion, $changes, $actor, $reason, $authority): int {
            $this->requireTransaction();
            SecurityChangeFence::acquire();
            $allowed = ['resource_key', 'operation_key', 'field_key', 'target_key', 'starts_at', 'ends_at'];
            if ($changes === [] || array_diff(array_keys($changes), $allowed) !== []
                || $reason === '' || trim($reason) !== $reason) {
                throw new InvalidArgumentException('Clearance modification request is invalid.');
            }
            /** @var object{governing_type: string, governing_id: string, subject_kind: string, subject_id: string,
             * business_id: string, resource_key: string, operation_key: string, field_key: string, target_key: string,
             * state: string, starts_at: string, ends_at: string|null, version: int}|null $row
             */
            $row = DB::table('sensitive_clearance_grants')->where('id', $grantId->value)
                ->where('governing_type', $governing->type)->where('governing_id', $governing->id->value)
                ->lockForUpdate()->first();
            if ($row === null || $row->version !== $expectedVersion
                || ! in_array($row->state, ['Active', 'Suspended'], true)
                || ($row->ends_at !== null && new DateTimeImmutable($row->ends_at) <= new DateTimeImmutable)) {
                throw new InvalidArgumentException('Clearance grant is unavailable, stale, or terminal.');
            }
            $accounts = $this->rowBeneficiaries($row, $actor);
            $before = $this->rowSnapshot($row);
            $selection = $this->selectorSnapshot($grantId, $expectedVersion);
            $nextSelection = $selection;
            $after = $before;
            $update = ['version' => $expectedVersion + 1, 'updated_at' => now()];
            foreach ($changes as $key => $value) {
                if (in_array($key, ['starts_at', 'ends_at'], true)) {
                    if (($key === 'starts_at' && ! $value instanceof DateTimeImmutable)
                        || ($key === 'ends_at' && $value !== null && ! $value instanceof DateTimeImmutable)) {
                        throw new InvalidArgumentException('Clearance validity changes require UTC timestamps.');
                    }
                    $normalized = $value instanceof DateTimeImmutable ? $value->format('Y-m-d\TH:i:s.uP') : '';
                } else {
                    if (! is_string($value) || trim($value) !== $value || $value === '') {
                        throw new InvalidArgumentException('Clearance boundary changes require canonical values.');
                    }
                    $normalized = $value;
                }
                $after[$key] = $normalized;
                $update[$key] = $value === null ? null : $normalized;
            }
            $starts = new DateTimeImmutable((string) $after['starts_at']);
            $ends = trim((string) $after['ends_at']) === '' ? null : new DateTimeImmutable((string) $after['ends_at']);
            if ($ends !== null && $ends <= $starts) {
                throw new InvalidArgumentException('Clearance end time must follow its start time.');
            }
            $element = $this->elements->get((string) $after['resource_key'], (string) $after['field_key']);
            if ($element->nonDisclosable) {
                throw new InvalidArgumentException('Non-disclosable security material cannot receive Clearance.');
            }
            if (array_intersect(array_keys($changes), ['resource_key', 'operation_key', 'field_key']) !== []) {
                $selector = ClearanceSelector::from($selection['selector']);
                $nextSelection = $this->selection($selector, (string) $after['resource_key'],
                    (string) $after['operation_key'], (string) $after['field_key']);
            }
            if ($before === $after) {
                throw new InvalidArgumentException('Clearance modification must change an applicable boundary or validity.');
            }
            $after['version'] = $expectedVersion + 1;
            $authority->authorize(new DataProtectionChange('clearances.modify', $governing, $grantId, [$this->encode([...$before, ...$selection])],
                [$this->encode([...$after, ...$nextSelection])], $accounts, $actor, $reason));
            if ($row->subject_kind === 'role') {
                $authority->authorize(new DataProtectionChange('clearances.expand', $governing, $grantId, [$this->encode([...$before, ...$selection])],
                    [$this->encode([...$after, ...$nextSelection])], $accounts, $actor, $reason));
            }
            $snapshot = [...$after, ...$nextSelection, 'reason' => $reason];
            $this->appendHistory($grantId->value, $expectedVersion + 1, 'Modified', $actor, $reason, $snapshot);
            DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->update($update);
            if ($row->subject_kind === 'role') {
                /** @var object{version: int}|null $role */
                $role = DB::table('authorization_roles')->where('id', $row->subject_id)
                    ->where('owner_kind', $governing->type)->where('owner_id', $governing->id->value)
                    ->where('state', 'Active')->lockForUpdate()->first(['version']);
                if ($role === null) {
                    throw new InvalidArgumentException('Clearance Role ceased to be eligible during modification.');
                }
                /** @var list<string> $assignments */
                $assignments = DB::table('authorization_role_assignments')->where('role_id', $row->subject_id)
                    ->whereNull('ended_at')->orderBy('id')->lockForUpdate()->pluck('id')->all();
                foreach ($assignments as $assignment) {
                    ClearanceRoleReviews::record($row->subject_id, $assignment, (int) $role->version,
                        [(object) ['id' => $grantId->value, 'version' => $expectedVersion + 1]]);
                }
            }

            return $expectedVersion + 1;
        }, 3);
    }

    /**
     * Explicit grant history projection. Scope and ceiling cover every included historical boundary.
     * Evidence payloads, actor references and data values are withheld.
     *
     * @return list<array{version: int, event: string, state: string, recorded_at: string}>
     */
    public function history(RoleOwner $owner, CanonicalIdentifier $grant, DataProtectionChangeAuthority $authority): array
    {
        return DB::transaction(function () use ($owner, $grant, $authority): array {
            DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
            if (! DB::table('sensitive_clearance_grants')->where('id', $grant->value)->where('governing_type', $owner->type)
                ->where('governing_id', $owner->id->value)->sharedLock()->exists()) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
            /** @var list<object{version: int, event: string, snapshot: string, recorded_at: string}> $rows */
            $rows = DB::table('sensitive_clearance_history')->where('grant_id', $grant->value)->orderBy('version')->sharedLock()->get()->all();
            $authority->authorize(new DataProtectionChange('clearances.view', $owner, $grant, [],
                array_map(static fn (object $row): string => $row->snapshot, $rows), []));
            (new SafeManagementProjection($this->elements))->requireFields('clearance_history_projection',
                $grant->value, ['version', 'event', 'state', 'recorded_at']);
            $projection = [];
            foreach ($rows as $row) {
                $snapshot = json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($snapshot) || ! is_string($snapshot['state'] ?? null)) {
                    throw new InvalidArgumentException('Authorization unavailable.');
                }
                $projection[] = ['version' => $row->version, 'event' => $row->event,
                    'state' => $snapshot['state'], 'recorded_at' => $row->recorded_at];
            }

            return $projection;
        }, 3);
    }

    /**
     * Resolve remaining effective sources for one affected beneficiary after a revocation.
     * Every returned source has independently passed the exact history disclosure boundary.
     *
     * @return list<string>
     */
    public function visibleRemainingSources(RoleOwner $owner, CanonicalIdentifier $revoked, CanonicalIdentifier $account,
        string $field, DataProtectionChangeAuthority $authority): array
    {
        return DB::transaction(function () use ($owner, $revoked, $account, $field, $authority): array {
            $this->history($owner, $revoked, $authority);
            /** @var object{subject_kind: string, subject_id: string, version: int, resource_key: string,
             * operation_key: string, field_key: string, target_key: string}|null $grant
             */
            $grant = DB::table('sensitive_clearance_grants')->where('id', $revoked->value)
                ->where('state', 'Revoked')->sharedLock()->first();
            if ($grant === null || ($grant->subject_kind === 'user' && $grant->subject_id !== $account->value)
                || ($grant->subject_kind === 'role' && ! DB::table('authorization_role_assignments')
                    ->where('role_id', $grant->subject_id)->where('account_id', $account->value)->whereNull('ended_at')->exists())) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
            $scope = new AuthorityScope;
            $context = $scope->accountContext($account);
            if (! $scope->available($context, $owner) || ! $scope->assigned($account, $context, $owner)) {
                return [];
            }
            $element = $this->elements->get($grant->resource_key, $field);
            $selection = $this->selectorSnapshot($revoked, $grant->version);
            $eligible = match ($selection['selector']) {
                ClearanceSelector::ExplicitDynamicEligible->value => in_array($grant->operation_key, $element->clearanceOperations, true),
                default => in_array($element->identity, $selection['selector_elements'], true),
            };
            if (! $eligible || $element->nonDisclosable) {
                return [];
            }
            $access = new ClearanceContext($owner->id->value, $grant->resource_key, $grant->operation_key,
                $field, $grant->target_key, true, $context->id->value);
            $remaining = (new DatabaseClearanceResolver(elements: $this->elements))->resolve($access, $account->value, new DateTimeImmutable);
            (new SafeManagementProjection($this->elements))->requireFields('remaining_clearance_source_projection',
                $revoked->value, ['id']);
            $visible = [];
            foreach ($remaining->grantIds as $source) {
                try {
                    $this->history($owner, CanonicalIdentifier::fromString($source), $authority);
                    $visible[] = $source;
                } catch (InvalidArgumentException) {
                    // Source visibility is independently bounded from the revoked grant.
                }
            }

            return $visible;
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
        DataProtectionChangeAuthority $authority,
    ): int {
        return DB::transaction(function () use ($governing, $grantId, $expectedVersion, $next, $actor, $reason, $authority): int {
            $this->requireTransaction();
            SecurityChangeFence::acquire();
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
            if ($next !== 'Expired' && $row->ends_at !== null && new DateTimeImmutable($row->ends_at) <= new DateTimeImmutable) {
                throw new InvalidArgumentException('Clearance has reached its terminal end time.');
            }
            $termination = $next === 'Terminated';
            $dependencyEnded = $termination && $this->dependencyEnded($row);
            $accounts = ($termination || $next === 'Expired')
                ? $this->terminationBeneficiaries($row)
                : $this->rowBeneficiaries($row, $actor, requireActiveSubject: $next === 'Active');
            $before = $this->rowSnapshot($row);
            $selection = $this->selectorSnapshot($grantId, $expectedVersion);
            $after = [...$before, 'state' => $next, 'version' => $expectedVersion + 1];
            $operation = match ($next) {
                'Suspended' => 'clearances.suspend',
                'Active' => 'clearances.restore',
                'Revoked' => 'clearances.revoke',
                'Expired', 'Terminated' => null,
                default => throw new InvalidArgumentException('Invalid clearance state.'),
            };
            if ($operation !== null) {
                $authority->authorize(new DataProtectionChange($operation, $governing, $grantId, [$this->encode([...$before, ...$selection])],
                    [$this->encode([...$after, ...$selection])], $accounts, $actor, $reason));
            }
            $restoration = null;
            if ($next === 'Active') {
                $restoration = (new DatabaseClearanceRestoration($this->elements))->evaluate($governing, $grantId, $expectedVersion,
                    $actor, $before, $accounts);
                if ($restoration->grant->value !== $grantId->value || $restoration->grantVersion !== $expectedVersion
                    || $restoration->governingType !== $governing->type
                    || $restoration->governingId->value !== $governing->id->value
                    || $restoration->actor->value !== $actor->value) {
                    throw new InvalidArgumentException('Clearance restoration evidence is not bound to this execution.');
                }
            }
            $now = new DateTimeImmutable;
            ClearanceLifecycle::transition($row->state, $next, $operation !== null,
                atEndTime: $row->ends_at !== null && new DateTimeImmutable($row->ends_at) <= $now,
                restorationReady: $restoration !== null,
                dependencyEnded: $dependencyEnded);

            $event = match ($next) {
                'Active' => 'Restored', 'Suspended' => 'Suspended', 'Expired' => 'Expired',
                'Revoked' => 'Revoked', 'Terminated' => 'Terminated',
            };
            $snapshot = [...$after, ...$selection, 'reason' => $reason];
            if ($restoration !== null) {
                $snapshot['restoration'] = $restoration->snapshot();
            }
            $this->appendHistory($grantId->value, $expectedVersion + 1, $event, $actor, $reason, $snapshot);
            DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->update([
                'state' => $next, 'version' => $expectedVersion + 1, 'updated_at' => now(),
            ]);
            if ($next === 'Active' && $row->subject_kind === 'role') {
                $roleVersion = DB::table('authorization_roles')->where('id', $row->subject_id)->value('version');
                if (! is_int($roleVersion)) {
                    throw new InvalidArgumentException('Clearance Role version is unavailable.');
                }
                /** @var list<string> $assignments */
                $assignments = DB::table('authorization_role_assignments')->where('role_id', $row->subject_id)
                    ->whereNull('ended_at')->orderBy('id')->lockForUpdate()->pluck('id')->all();
                foreach ($assignments as $assignment) {
                    ClearanceRoleReviews::record($row->subject_id, $assignment, $roleVersion,
                        [(object) ['id' => $grantId->value, 'version' => $expectedVersion + 1]]);
                }
            }

            return $expectedVersion + 1;
        }, 3);
    }

    /** @return array{selector: string, selector_elements: list<string>} */
    private function selectorSnapshot(CanonicalIdentifier $grant, int $version): array
    {
        $history = DB::table('sensitive_clearance_history')->where('grant_id', $grant->value)->where('version', $version)
            ->value('snapshot');
        if (! is_string($history)) {
            throw new InvalidArgumentException('Clearance selector history is unavailable.');
        }
        $snapshot = json_decode($history, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($snapshot) || ! isset($snapshot['selector'])) {
            throw new InvalidArgumentException('Persisted Clearance selector is unavailable.');
        }
        $kind = $snapshot['selector'];
        $ids = $snapshot['selector_elements'] ?? null;
        if (! is_string($kind) || ClearanceSelector::tryFrom($kind) === null
            || ! is_array($ids) || ! array_is_list($ids) || array_filter($ids, 'is_string') !== $ids || $ids === []) {
            throw new InvalidArgumentException('Invalid persisted Clearance selector.');
        }

        return ['selector' => $kind, 'selector_elements' => $ids];
    }

    /** @param list<string> $selected
     * @return array{selector: string, selector_elements: list<string>}
     */
    private function selection(ClearanceSelector $selector, string $resource, string $operation, string $field, array $selected = []): array
    {
        $anchor = $this->elements->get($resource, $field);
        $ids = [$anchor->identity];
        if ($selected !== []) {
            if ($selector !== ClearanceSelector::Selected
                || ! in_array($anchor->identity, $selected, true)
                || count($selected) !== count(array_unique($selected))
                || array_diff($selected, $this->elements->clearanceSelection($resource, $operation)) !== []) {
                throw new InvalidArgumentException('Selected Clearance fields are invalid for the exact operation.');
            }
            $ids = $selected;
            sort($ids);
        } elseif ($selector !== ClearanceSelector::Selected) {
            $ids = $this->elements->clearanceSelection($resource, $operation);
            if (! in_array($anchor->identity, $ids, true)) {
                throw new InvalidArgumentException('Clearance selector has no supported eligibility for its anchor.');
            }
        }

        return ['selector' => $selector->value, 'selector_elements' => $ids];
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

    /** @return list<string> */
    public function currentBeneficiaries(RoleOwner $owner, CanonicalIdentifier $grant, CanonicalIdentifier $actor): array
    {
        SecurityChangeFence::assertHeld();
        /** @var object{subject_kind:string,subject_id:string,governing_type:string,governing_id:string}|null $row */
        $row = DB::table('sensitive_clearance_grants')->where('id', $grant->value)
            ->where('governing_type', $owner->type)->where('governing_id', $owner->id->value)->lockForUpdate()->first();

        return $this->rowBeneficiaries($row ?? throw new InvalidArgumentException('Missing Clearance.'), $actor);
    }

    /** @param object{subject_kind: string, subject_id: string, governing_type: string, governing_id: string} $grant
     * @return list<string>
     */
    private function rowBeneficiaries(object $grant, CanonicalIdentifier $actor, bool $requireActiveSubject = false): array
    {
        if ($grant->subject_kind === 'user') {
            $user = DB::table('user_masters')->where('id', $grant->subject_id)->lockForUpdate()->first(['id', 'state']);
            if ($user === null || $user->state === 'Terminated' || ($requireActiveSubject && $user->state !== 'Active')
                || $actor->value === $grant->subject_id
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

    /** @param object{subject_kind: string, subject_id: string, business_id: string,
     * governing_type: string, governing_id: string, target_key: string} $grant
     */
    private function dependencyEnded(object $grant): bool
    {
        // Permanent account, Role, governing/context business, and registered account/business target loss
        // is sufficient for this exact grant. Temporary inactivity never terminates a grant.
        $businessIds = [$grant->business_id];
        if (in_array($grant->governing_type, ['provider', 'organization', 'distributor', 'shop'], true)) {
            $businessIds[] = $grant->governing_id;
        }

        if (DB::table('user_masters')->where('id', $grant->subject_id)->where('state', 'Terminated')->exists()
            || ($grant->subject_kind === 'role' && DB::table('authorization_roles')->where('id', $grant->subject_id)
                ->where('state', 'Archived')->exists())
            || DB::table('business_entities')->whereIn('id', array_values(array_unique($businessIds)))
                ->where('state', 'Closed')->exists()) {
            return true;
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $grant->target_key) !== 1) {
            return false;
        }

        return DB::table('user_masters')->where('id', $grant->target_key)->where('state', 'Terminated')->exists()
            || DB::table('business_entities')->where('id', $grant->target_key)->where('state', 'Closed')->exists();
    }

    /** @param object{subject_kind: string, subject_id: string} $grant
     * @return list<string>
     */
    private function terminationBeneficiaries(object $grant): array
    {
        if ($grant->subject_kind === 'user') {
            return [$grant->subject_id];
        }

        /** @var list<string> $accounts */
        $accounts = DB::table('authorization_role_assignments')->where('role_id', $grant->subject_id)
            ->orderBy('account_id')->lockForUpdate()->pluck('account_id')->all();

        return array_values(array_unique($accounts));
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
            'state' => $grant->state, 'starts_at' => $grant->startsAt->format('Y-m-d\TH:i:s.uP'),
            'ends_at' => $grant->endsAt?->format('Y-m-d\TH:i:s.uP') ?? '', 'version' => 1, 'reason' => $reason];
    }

    /** @param array<string, mixed> $snapshot
     * @throws JsonException
     */
    private function appendHistory(string $grant, int $version, string $event, CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('sensitive_clearance_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'grant_id' => $grant, 'version' => $version,
            'event' => $event, 'actor_id' => $actor->value, 'reason' => $reason,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $value */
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
