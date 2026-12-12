<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Security\SecurityAccounts;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Bounded links to exact independent sources. This reader is consumed by CentralAuthorization.
 *
 * @phpstan-type Delegation object{id: string, kind: string, issuer_id: string, recipient_id: string, issuer_context_id: string, recipient_context_id: string, operation_permission_id: string, operation_source_id: string, operation_sources: string, delegation_source_id: string, target_id: string, targets: string, state: string, starts_at: string, ends_at: string, version: int}&\stdClass
 */
final readonly class AuthorityDelegations
{
    public function __construct(
        private AuthorityScope $scopes = new AuthorityScope,
        private IndependentGrant $independent = new IndependentGrant,
        private AuthorityRestrictions $restrictions = new AuthorityRestrictions,
    ) {}

    /**
     * @param  list<string>  $managed
     * @return list<string> Exact eligible delegation identities for this combination.
     */
    public function effective(
        CanonicalIdentifier $recipient,
        RoleOwner $working,
        RoleOwner $target,
        CanonicalIdentifier $permission,
        array $managed = [],
        ?CanonicalIdentifier $record = null,
        ?CanonicalIdentifier $recordAccount = null,
    ): array {
        AuthorityEvidence::requireTransaction();
        /** @var list<Delegation> $rows */
        $rows = DB::table('authorization_delegations')->where('recipient_id', $recipient->value)
            ->where('recipient_context_id', $working->id->value)->whereJsonContains('targets', $target->id->value)
            ->whereJsonContainsKey('operation_sources->'.$permission->value)->where('kind', $managed === [] ? 'operational' : 'administrative')
            ->orderBy('id')->sharedLock()->get()->all();
        $available = [];
        $at = CarbonImmutable::now();
        foreach ($rows as $row) {
            if (AuthorityLifecycle::state($row->state, $row->starts_at, $row->ends_at, $at) !== 'Active'
                || $this->blocked($row, $target->id->value, $managed === [] ? [$permission->value] : $managed)
                || ! $this->valid($row, $managed, targetId: $target->id->value, permissionId: $permission->value, record: $record, recordAccount: $recordAccount)) {
                continue;
            }
            $available[] = $row->id;
        }

        return $available;
    }

    /**
     * The qualified issuer path has already established an exact current actor session.
     * The guard must validate the owning proof, impact and applicable approval.
     *
     * @param  list<string>  $managed
     * @param  list<CanonicalIdentifier>  $additionalTargets
     * @param  list<string>  $additionalPermissions
     */
    public function create(
        AuthorityChangeGuard $guard,
        CanonicalIdentifier $issuer,
        RoleOwner $issuerContext,
        CanonicalIdentifier $recipient,
        RoleOwner $recipientContext,
        RoleOwner $target,
        CanonicalIdentifier $permission,
        string $kind,
        array $managed,
        CarbonImmutable $starts,
        CarbonImmutable $ends,
        string $reason,
        array $additionalTargets = [],
        array $additionalPermissions = [],
        ?CanonicalIdentifier $exactOperationSource = null,
    ): CanonicalIdentifier {
        AdministrativeLockout::serializeChange();
        $this->lockAccounts($issuer->value, $recipient->value);
        $at = CarbonImmutable::now();
        $id = CanonicalIdentifier::generate();
        if ($issuer->value === $recipient->value || ! in_array($kind, ['operational', 'administrative'], true)
            || $ends->lte($at) || $ends->lte($starts) || (($kind === 'operational') !== ($managed === []))
            || SecurityAccounts::isProtected($issuer->value) || SecurityAccounts::isProtected($recipient->value)) {
            throw new InvalidArgumentException('Delegation creation unavailable.');
        }
        if ($kind !== 'operational' && $additionalPermissions !== []) {
            throw new InvalidArgumentException('Administrative authority requires one management capability.');
        }
        $operationSources = $this->currentSources($issuer, $issuerContext, [$permission->value, ...$additionalPermissions]);
        if ($exactOperationSource !== null) {
            $operationSources[$permission->value] = $this->independent->source($issuer, $issuerContext, $permission,
                exactSource: $exactOperationSource->value) ?? throw new InvalidArgumentException('Exact Delegation source is unavailable.');
        }
        $delegationPermission = $this->delegationPermission();
        $data = [
            'id' => $id->value, 'kind' => $kind, 'issuer_id' => $issuer->value, 'recipient_id' => $recipient->value,
            'issuer_context_id' => $issuerContext->id->value, 'recipient_context_id' => $recipientContext->id->value,
            'target_id' => $target->id->value, 'targets' => $this->encodeTargets([$target->id, ...$additionalTargets]), 'operation_permission_id' => $permission->value,
            'operation_source_id' => $operationSources[$permission->value], 'operation_sources' => json_encode($operationSources, JSON_THROW_ON_ERROR),
            'delegation_source_id' => $this->independent->source($issuer, $issuerContext, $delegationPermission) ?? throw new InvalidArgumentException('Independent delegation authority is required.'),
            'state' => $starts->gt($at) ? 'Scheduled' : 'Active', 'starts_at' => $starts->format('Y-m-d\TH:i:s.uP'),
            'ends_at' => $ends->format('Y-m-d\TH:i:s.uP'), 'version' => 1,
        ];
        $ceilings = [];
        $keys = $kind === 'operational' ? array_keys($operationSources) : $managed;
        foreach (array_unique($keys) as $key) {
            $source = $this->independent->source($issuer, $issuerContext, CanonicalIdentifier::fromString($key), 'manage');
            if ($source === null) {
                throw new InvalidArgumentException('Delegation exceeds independent management authority.');
            }
            $ceilings[$key] = $source;
        }
        if (! $this->validTargets((object) $data, $managed, $ceilings)) {
            throw new InvalidArgumentException('Delegation source, eligibility or scope unavailable.');
        }
        $guard->verify('delegation.create', $issuer, [], [...$data, 'ceilings' => $ceilings], $reason);
        DB::table('authorization_delegations')->insert($data);
        foreach ($ceilings as $key => $source) {
            DB::table('authorization_delegation_ceilings')->insert([
                'delegation_id' => $id->value, 'managed_permission_id' => $key, 'grant_source_id' => $source,
            ]);
        }
        AuthorityEvidence::append($id->value, 1, $issuer, 'create', $reason, [...$data, 'ceilings' => $ceilings], $at);

        return $id;
    }

    /** Versioned lifecycle, scope and duration changes use current independent authority.
     *
     * @param  list<CanonicalIdentifier>|null  $targets
     * @param  list<string>|null  $managedPermissions
     * @param  list<string>|null  $operationalPermissions
     */
    public function change(
        AuthorityChangeGuard $guard,
        CanonicalIdentifier $id,
        int $version,
        string $action,
        string $reason,
        ?CanonicalIdentifier $actor = null,
        ?CarbonImmutable $ends = null,
        bool $replaceIndependentSource = false,
        ?array $targets = null,
        ?CanonicalIdentifier $reviewTarget = null,
        ?array $managedPermissions = null,
        ?array $operationalPermissions = null,
    ): void {
        AdministrativeLockout::serializeChange();
        $row = $this->find($id);
        $this->lockAccounts($row->issuer_id, $row->recipient_id);
        $row = $this->find($id, lock: true);
        $at = CarbonImmutable::now();
        /** @var array{id: string, version: int, ...} $before */
        $before = get_object_vars($row);
        $after = $before;
        $current = AuthorityLifecycle::state($row->state, $row->starts_at, $row->ends_at, $at);
        if ($row->version !== $version || AuthorityLifecycle::terminal($row->state)
            || ($actor?->value === $row->recipient_id && $action !== 'relinquish')) {
            throw new InvalidArgumentException('Stale or unavailable Delegation.');
        }
        if ($action === 'modify' || $action === 'review') {
            if (AuthorityLifecycle::terminal($current) || ($action === 'modify' && $ends !== null && ($ends->lte($at)
                || $ends->lte(CarbonImmutable::parse($row->starts_at))))) {
                throw new InvalidArgumentException('Delegation modification unavailable.');
            }
            $after['state'] = $current;
            if ($action === 'modify') {
                $after['ends_at'] = $ends?->toISOString() ?? $row->ends_at;
                $after['targets'] = $targets === null ? $row->targets : $this->encodeTargets($targets);
            }
        } else {
            $transition = $action === 'relinquish' && $actor?->value === $row->recipient_id ? 'revoke' : $action;
            $after['state'] = AuthorityLifecycle::transition('delegation', $row->state, $row->starts_at, $row->ends_at, $transition, $at);
        }
        $ceilings = $this->ceilings($row->id);
        $priorCeilings = $ceilings;
        if ($managedPermissions !== null) {
            if ($action !== 'modify' || $row->kind !== 'administrative' || $managedPermissions === []) {
                throw new InvalidArgumentException('Managed Permissions may be changed only by administrative modification.');
            }
            $issuer = CanonicalIdentifier::fromString($row->issuer_id);
            $issuerContext = $this->scopes->resolve(CanonicalIdentifier::fromString($row->issuer_context_id));
            $ceilings = array_intersect_key($ceilings, array_flip($managedPermissions));
            foreach (array_diff($managedPermissions, array_keys($ceilings)) as $permission) {
                $ceilings[$permission] = $this->independent->source($issuer, $issuerContext, CanonicalIdentifier::fromString($permission), 'manage')
                    ?? throw new InvalidArgumentException('Independent management ceiling unavailable.');
            }
        }
        if ($operationalPermissions !== null) {
            if ($action !== 'modify' || $row->kind !== 'operational' || $operationalPermissions === []) {
                throw new InvalidArgumentException('Operational Permission modification unavailable.');
            }
            $issuer = CanonicalIdentifier::fromString($row->issuer_id);
            $context = $this->scopes->resolve(CanonicalIdentifier::fromString($row->issuer_context_id));
            $sources = array_intersect_key($this->operationSources($row->operation_sources), array_flip($operationalPermissions));
            $added = array_values(array_diff($operationalPermissions, array_keys($sources)));
            $sources += $this->currentSources($issuer, $context, $added);
            $after['operation_sources'] = json_encode($sources, JSON_THROW_ON_ERROR);
            $ceilings = array_intersect_key($ceilings, $sources);
            foreach ($added as $key) {
                $ceilings[$key] = $this->independent->source($issuer, $context, CanonicalIdentifier::fromString($key), 'manage')
                    ?? throw new InvalidArgumentException('Independent grant authority unavailable.');
            }
        }
        if ($replaceIndependentSource) {
            if ($action !== 'review') {
                throw new InvalidArgumentException('Independent source replacement requires explicit review.');
            }
            $issuer = CanonicalIdentifier::fromString($row->issuer_id);
            $context = $this->scopes->resolve(CanonicalIdentifier::fromString($row->issuer_context_id));
            $sources = $this->currentSources($issuer, $context, array_keys($this->operationSources($row->operation_sources)));
            $after['operation_source_id'] = $sources[$row->operation_permission_id] ?? $row->operation_source_id;
            $after['operation_sources'] = json_encode($sources, JSON_THROW_ON_ERROR);
            $after['delegation_source_id'] = $this->independent->source($issuer, $context, $this->delegationPermission())
                ?? throw new InvalidArgumentException('Replacement delegation source unavailable.');
            foreach (array_keys($ceilings) as $key) {
                $ceilings[$key] = $this->independent->source($issuer, $context, CanonicalIdentifier::fromString($key), 'manage')
                    ?? throw new InvalidArgumentException('Replacement grant authority unavailable.');
            }
        }
        /** @var Delegation $next */
        $next = (object) $after;
        if (in_array($action, ['review', 'modify', 'resume'], true)
            && ! $this->validTargets($next, $row->kind === 'operational' ? [] : array_keys($ceilings), $ceilings,
                $action === 'review' ? $reviewTarget?->value : null)) {
            throw new InvalidArgumentException('Delegation no longer has its recorded independent authority.');
        }
        $after['version'] = $version + 1;
        $guard->verify('delegation.'.$action, $actor, [...$before, 'ceilings' => $priorCeilings], [...$after, 'ceilings' => $ceilings], $reason);
        DB::table('authorization_delegations')->where('id', $id->value)->update($after);
        if ($ceilings !== $priorCeilings) {
            DB::table('authorization_delegation_ceilings')->where('delegation_id', $id->value)
                ->whereIn('managed_permission_id', array_diff(array_keys($priorCeilings), array_keys($ceilings)))->delete();
            foreach ($ceilings as $key => $source) {
                DB::table('authorization_delegation_ceilings')->upsert([
                    'delegation_id' => $id->value, 'managed_permission_id' => $key, 'grant_source_id' => $source,
                ], ['delegation_id', 'managed_permission_id'], ['grant_source_id']);
            }
        }
        if ($action === 'review') {
            $this->clearReview($row, $reviewTarget?->value);
        }
        $effectiveAt = $action === 'clock' ? CarbonImmutable::parse($after['state'] === 'Expired' ? $row->ends_at : $row->starts_at) : $at;
        AuthorityEvidence::append($id->value, $version + 1, $actor, $action, $reason, [...$after, 'ceilings' => $ceilings], $effectiveAt);
    }

    /** @return list<object> */
    public function history(AuthorityChangeGuard $guard, CanonicalIdentifier $actor, CanonicalIdentifier $id): array
    {
        AuthorityEvidence::requireTransaction();
        $row = $this->find($id);
        /** @var array<string,mixed> $data */
        $data = get_object_vars($row);
        $guard->verify('delegation.history', $actor, $data, $data, 'Authority history');

        return AuthorityEvidence::history($id);
    }

    /**
     * @param  Delegation  $row
     * @param  list<string>  $managed
     * @param  array<string, string>|null  $ceilings
     */
    private function valid(
        object $row,
        array $managed,
        ?array $ceilings = null,
        ?string $targetId = null,
        ?string $permissionId = null,
        ?CanonicalIdentifier $record = null,
        ?CanonicalIdentifier $recordAccount = null,
    ): bool {
        try {
            $issuer = CanonicalIdentifier::fromString($row->issuer_id);
            $recipient = CanonicalIdentifier::fromString($row->recipient_id);
            $issuerContext = $this->scopes->resolve(CanonicalIdentifier::fromString($row->issuer_context_id));
            $recipientContext = $this->scopes->resolve(CanonicalIdentifier::fromString($row->recipient_context_id));
            $target = $this->scopes->resolve(CanonicalIdentifier::fromString($targetId ?? $row->target_id));
            $permission = CanonicalIdentifier::fromString($permissionId ?? $row->operation_permission_id);
            $source = $this->operationSources($row->operation_sources)[$permission->value] ?? null;
            if ($source === null) {
                return false;
            }
            $delegationPermission = $this->delegationPermission();
            if (! $this->participant($issuer, $issuerContext) || ! $this->participant($recipient, $recipientContext)
                || ($issuerContext->id->value !== $recipientContext->id->value
                    && ($row->kind !== 'administrative' || ! $this->scopes->isDirectChild($issuerContext, $recipientContext)))
                || ! $this->independent->inScope($issuer, $issuerContext, $target)
                || ! $this->independent->inScope($recipient, $recipientContext, $target)
                || $this->restrictions->blocks($issuer, $issuerContext, $target, $permission, $record, $recordAccount)
                || $this->restrictions->blocks($issuer, $issuerContext, $target, $delegationPermission)) {
                return false;
            }

            /** @var object{max_seconds: int, managed_permissions: string}|null $eligibility */
            $eligibility = DB::table('authorization_delegation_eligibility')->where('permission_id', $permission->value)
                ->where('kind', $row->kind)->where('context_kind', $recipientContext->type)->where('enabled', true)->sharedLock()->first();
            if ($eligibility === null || CarbonImmutable::parse($row->ends_at)->greaterThan(
                CarbonImmutable::parse($row->starts_at)->addSeconds($eligibility->max_seconds))
                || ! $this->availablePermission($permission->value, $target->type)
                || $permission->value === $delegationPermission->value
                || $this->independent->source($issuer, $issuerContext, $permission, exactSource: $source) === null
                || $this->independent->source($issuer, $issuerContext, $delegationPermission, exactSource: $row->delegation_source_id) === null
                || ($row->kind === 'administrative' && array_diff($managed, AuthorityEvidence::targets($eligibility->managed_permissions)) !== [])) {
                return false;
            }
            $ceilings ??= $this->ceilings($row->id);
            $required = $row->kind === 'operational' ? [$permission->value] : $managed;
            foreach ($required as $key) {
                if (! isset($ceilings[$key]) || ! $this->availablePermission($key, $target->type)
                    || $this->restrictions->blocks($issuer, $issuerContext, $target, CanonicalIdentifier::fromString($key))
                    || $this->independent->source($issuer, $issuerContext, CanonicalIdentifier::fromString($key), 'manage', $ceilings[$key]) === null) {
                    return false;
                }
            }

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param  Delegation  $row
     * @param  list<string>  $managed
     * @param  array<string, string>  $ceilings
     */
    private function validTargets(object $row, array $managed, array $ceilings, ?string $reviewTarget = null): bool
    {
        $targets = AuthorityEvidence::targets($row->targets);
        if ($reviewTarget !== null && ! in_array($reviewTarget, $targets, true)) {
            return false;
        }
        foreach ($reviewTarget === null ? $targets : [$reviewTarget] as $target) {
            foreach (array_keys($this->operationSources($row->operation_sources)) as $permission) {
                if (! $this->valid($row, $managed, $ceilings, $target, $permission)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return array<string, string> */
    private function operationSources(string $json): array
    {
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $sources = [];
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Delegation operation sources unavailable.');
        }
        foreach ($decoded as $permission => $source) {
            if (! is_string($permission) || ! is_string($source)) {
                throw new InvalidArgumentException('Delegation operation source unavailable.');
            }
            $sources[CanonicalIdentifier::fromString($permission)->value] = CanonicalIdentifier::fromString($source)->value;
        }

        return $sources;
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, string>
     */
    private function currentSources(CanonicalIdentifier $issuer, RoleOwner $context, array $permissions): array
    {
        $sources = [];
        foreach (array_unique($permissions) as $id) {
            $sources[$id] = $this->independent->source($issuer, $context, CanonicalIdentifier::fromString($id))
                ?? throw new InvalidArgumentException('Independent operation source is required.');
        }

        return $sources;
    }

    /** @param list<CanonicalIdentifier> $targets */
    private function encodeTargets(array $targets): string
    {
        $ids = array_map(static fn (CanonicalIdentifier $target): string => $target->value, $targets);
        sort($ids);
        if ($targets === [] || count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Delegation requires a unique, explicit target set.');
        }

        return json_encode($ids, JSON_THROW_ON_ERROR);
    }

    /** @param Delegation $row */
    private function clearReview(object $row, ?string $target): void
    {
        $blocks = DB::table('authorization_restoration_blocks')->where('authority_id', $row->id);
        if ($target === null) {
            $blocks->delete();

            return;
        }
        /** @var list<string> $global */
        $global = (clone $blocks)->where('target_id', $row->id)->pluck('reason')->all();
        foreach (array_diff(AuthorityEvidence::targets($row->targets), [$target]) as $remaining) {
            foreach ($global as $reason) {
                DB::table('authorization_restoration_blocks')->insertOrIgnore([
                    'authority_id' => $row->id, 'target_id' => $remaining, 'reason' => $reason,
                ]);
            }
        }
        $blocks->whereIn('target_id', [$row->id, $target])->delete();
    }

    private function availablePermission(string $permission, string $target): bool
    {
        return DB::table('authorization_permissions')->where('id', $permission)->where('active', true)
            ->whereJsonContains('applicability', $target)->sharedLock()->first(['id']) !== null;
    }

    private function participant(CanonicalIdentifier $account, RoleOwner $context): bool
    {
        if (DB::table('user_masters')->where('id', $account->value)->sharedLock()->value('state') !== 'Active') {
            return false;
        }
        $home = $this->scopes->accountContext($account);

        return $home->id->value === $context->id->value
            || ($this->scopes->isDirectChild($home, $context) && $this->scopes->associated($account, $context));
    }

    private function delegationPermission(): CanonicalIdentifier
    {
        $id = DB::table('authorization_permissions')->where('operation_key', 'delegations.issue')->where('active', true)->sharedLock()->value('id');

        return is_string($id) ? CanonicalIdentifier::fromString($id) : throw new InvalidArgumentException('Delegation operation unavailable.');
    }

    /**
     * @param  Delegation  $row
     * @param  list<string>  $managed
     */
    private function blocked(object $row, string $target, array $managed): bool
    {
        $reasons = array_map(static fn (string $id): string => 'managed:'.$id, $managed);

        return DB::table('authorization_restoration_blocks')->where('authority_id', $row->id)
            ->whereIn('target_id', [$row->id, $target])
            ->where(function (Builder $query) use ($reasons): void {
                $query->where('reason', 'not like', 'managed:%')->orWhereIn('reason', $reasons);
            })->sharedLock()->first(['authority_id']) !== null;
    }

    /** @return array<string, string> */
    private function ceilings(string $id): array
    {
        /** @var array<string, string> $sources */
        $sources = DB::table('authorization_delegation_ceilings')->where('delegation_id', $id)
            ->orderBy('managed_permission_id')->sharedLock()->pluck('grant_source_id', 'managed_permission_id')->all();

        return $sources;
    }

    /** @return Delegation */
    private function find(CanonicalIdentifier $id, bool $lock = false): object
    {
        $query = DB::table('authorization_delegations')->where('id', $id->value);
        /** @var Delegation|null $row */
        $row = ($lock ? $query->lockForUpdate() : $query)->first();

        return $row ?? throw new InvalidArgumentException('Delegation unavailable.');
    }

    private function lockAccounts(string $issuer, string $recipient): void
    {
        DB::table('user_masters')->whereIn('id', [$issuer, $recipient])->orderBy('id')->lockForUpdate()->get(['id']);
    }
}
