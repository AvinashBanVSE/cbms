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
 * Direct Deny governance, exact-parent carve-outs and effective precedence under the evaluator.
 *
 * @phpstan-type Restriction object{id: string, kind: string, parent_id: ?string, subject_id: string, context_id: string, governor_id: string, anchor_id: string, permission_id: string, selector: string, targets: string, record_family: ?string, record_account_id: ?string, creator_id: string, provenance: string, state: string, starts_at: string, ends_at: ?string, version: int}&\stdClass
 */
final readonly class AuthorityRestrictions
{
    public function __construct(private AuthorityScope $scope = new AuthorityScope) {}

    public function blocks(
        CanonicalIdentifier $subject,
        RoleOwner $working,
        RoleOwner $target,
        CanonicalIdentifier $permission,
        ?CanonicalIdentifier $record = null,
        ?CanonicalIdentifier $recordAccount = null,
    ): bool {
        AuthorityEvidence::requireTransaction();
        $at = CarbonImmutable::now();
        /** @var list<Restriction> $denies */
        $denies = DB::table('authorization_restrictions')->where('kind', 'deny')
            ->where('subject_id', $subject->value)->where('context_id', $working->id->value)
            ->where('permission_id', $permission->value)->orderBy('id')->sharedLock()->get()->all();
        foreach ($denies as $deny) {
            if (! $this->matches($deny, $target, $record, $recordAccount, $at)) {
                continue;
            }
            $waived = false;
            /** @var list<Restriction> $exceptions */
            $exceptions = DB::table('authorization_restrictions')->where('parent_id', $deny->id)->orderBy('id')->sharedLock()->get()->all();
            foreach ($exceptions as $exception) {
                if ($this->matches($exception, $target, $record, $recordAccount, $at)
                    && ! DB::table('authorization_restoration_blocks')->where('authority_id', $exception->id)
                        ->whereIn('target_id', [$exception->id, $target->id->value, $record->value ?? $target->id->value])
                        ->sharedLock()->first(['authority_id'])) {
                    $waived = true;
                    break;
                }
            }
            if (! $waived) {
                return true;
            }
        }

        return false;
    }

    /**
     * Uses the existing PostgreSQL owning transaction. Snapshot members must come from the
     * governing operation's verified capture, and Dynamic requires separately verified authority.
     *
     * @param  list<CanonicalIdentifier>  $members
     */
    public function create(
        AuthorityChangeGuard $guard,
        CanonicalIdentifier $actor,
        CanonicalIdentifier $subject,
        RoleOwner $governor,
        RoleOwner $context,
        RoleOwner $anchor,
        CanonicalIdentifier $permission,
        string $selector,
        array $members,
        CarbonImmutable $starts,
        ?CarbonImmutable $ends,
        string $reason,
        string $provenance,
        ?CanonicalIdentifier $parent = null,
        ?CanonicalIdentifier $sessionAccount = null,
    ): CanonicalIdentifier {
        AdministrativeLockout::serializeChange();
        SecurityAccounts::lock($subject);
        $at = CarbonImmutable::now();
        $kind = $parent === null ? 'deny' : 'exception';
        if ($actor->value === $subject->value || SecurityAccounts::isProtected($subject->value)
            || ($ends !== null && ($ends->lte($at) || $ends->lte($starts)))) {
            throw new InvalidArgumentException('Restriction creation unavailable.');
        }
        $id = CanonicalIdentifier::generate();
        $data = [
            'id' => $id->value, 'kind' => $kind, 'parent_id' => $parent?->value,
            'subject_id' => $subject->value, 'context_id' => $context->id->value, 'governor_id' => $governor->id->value,
            'anchor_id' => $anchor->id->value, 'permission_id' => $permission->value,
            'selector' => $selector, 'targets' => $this->encodedMembers($members),
            'record_family' => $sessionAccount === null ? null : 'session', 'record_account_id' => $sessionAccount?->value,
            'creator_id' => $actor->value, 'provenance' => $provenance, 'state' => $starts->gt($at) ? 'Scheduled' : 'Active',
            'starts_at' => $starts->format('Y-m-d\TH:i:s.uP'), 'ends_at' => $ends?->toISOString(), 'version' => 1,
        ];
        $this->validate((object) $data, $at);
        if ($kind === 'deny' && DB::table('authorization_restrictions')
            ->where('kind', 'deny')->where('subject_id', $subject->value)->where('context_id', $context->id->value)
            ->where('governor_id', $governor->id->value)->where('anchor_id', $anchor->id->value)->where('permission_id', $permission->value)
            ->where('targets', $data['targets'])->where('record_account_id', $sessionAccount?->value)
            ->whereIn('state', ['Scheduled', 'Active'])->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $at))->sharedLock()->first(['id']) !== null) {
            throw new InvalidArgumentException('An equivalent Direct Deny already exists.');
        }
        $guard->verify($kind.'.create', $actor, [], $data, $reason);
        DB::table('authorization_restrictions')->insert($data);
        AuthorityEvidence::append($id->value, 1, $actor, 'create', $reason, $data, $at);

        return $id;
    }

    /**
     * Authenticated owning or qualified system operation. An explicit review only clears the
     * named affected coverage, after validating that its original Parent still covers it.
     *
     * @param  list<CanonicalIdentifier>|null  $members
     */
    public function change(
        AuthorityChangeGuard $guard,
        CanonicalIdentifier $id,
        int $version,
        string $action,
        string $reason,
        ?CanonicalIdentifier $actor = null,
        ?array $members = null,
        ?CarbonImmutable $starts = null,
        ?CarbonImmutable $ends = null,
        ?CanonicalIdentifier $reviewTarget = null,
        bool $removeEnd = false,
    ): void {
        AdministrativeLockout::serializeChange();
        $subject = $this->find($id->value, lock: false)->subject_id;
        SecurityAccounts::lock(CanonicalIdentifier::fromString($subject));
        $row = $this->find($id->value);
        $at = CarbonImmutable::now();
        if ($row->version !== $version || $actor?->value === $subject) {
            throw new InvalidArgumentException('Stale or unavailable restriction.');
        }
        /** @var array{id: string, version: int, ...} $before */
        $before = get_object_vars($row);
        $current = AuthorityLifecycle::state($row->state, $row->starts_at, $row->ends_at, $at);
        $after = $before;
        if ($action === 'modify' || $action === 'review') {
            if (AuthorityLifecycle::terminal($current) || ($starts !== null && $current !== 'Scheduled')
                || ($action === 'review' && ($row->kind !== 'exception' || $reviewTarget === null))) {
                throw new InvalidArgumentException('Restriction modification unavailable.');
            }
            $after['state'] = $current;
            if ($action === 'modify') {
                $after['targets'] = $members === null ? $row->targets : $this->encodedMembers($members);
                $after['starts_at'] = $starts?->toISOString() ?? $row->starts_at;
                $after['ends_at'] = $removeEnd ? null : ($ends?->toISOString() ?? $row->ends_at);
            }
            /** @var Restriction $next */
            $next = (object) $after;
            $this->validate($next, $at);
        } else {
            $after['state'] = AuthorityLifecycle::transition($row->kind, $row->state, $row->starts_at, $row->ends_at, $action, $at);
            if ($action === 'resume') {
                /** @var Restriction $next */
                $next = (object) $after;
                $this->validate($next, $at);
            }
        }
        $review = null;
        if ($action === 'review' && $reviewTarget !== null) {
            $review = DB::table('authorization_restoration_blocks')->where('authority_id', $id->value)->where('target_id', $reviewTarget->value);
            if ($review->lockForUpdate()->first(['authority_id']) === null) {
                throw new InvalidArgumentException('No matching restoration review.');
            }
        }
        $after['version'] = $version + 1;
        $guard->verify($row->kind.'.'.$action, $actor, $before, [...$after, 'review_target' => $reviewTarget?->value], $reason);
        $effectiveAt = $action === 'clock' ? CarbonImmutable::parse($after['state'] === 'Expired' ? $row->ends_at : $row->starts_at) : $at;
        $this->persist($after, $actor, $action, $reason, $effectiveAt);
        $review?->delete();
        if ($row->kind === 'deny' && ($action === 'modify' || AuthorityLifecycle::terminal($after['state']))) {
            /** @var Restriction $next */
            $next = (object) $after;
            $this->reconcileChildren($row, $next, $actor, $effectiveAt);
        }
    }

    /** @return list<object> */
    public function history(AuthorityChangeGuard $guard, CanonicalIdentifier $actor, CanonicalIdentifier $id): array
    {
        AuthorityEvidence::requireTransaction();
        $row = $this->find($id->value, lock: false);
        /** @var array<string,mixed> $data */
        $data = get_object_vars($row);
        $guard->verify($row->kind.'.history', $actor, $data, $data, 'Authority history');

        return AuthorityEvidence::history($id);
    }

    /** @param Restriction $rule */
    private function matches(object $rule, RoleOwner $target, ?CanonicalIdentifier $record, ?CanonicalIdentifier $recordAccount, CarbonImmutable $at): bool
    {
        if (AuthorityLifecycle::state($rule->state, $rule->starts_at, $rule->ends_at, $at) !== 'Active') {
            return false;
        }
        if ($rule->record_family !== null) {
            return $rule->record_family === 'session' && $record !== null && $recordAccount?->value === $rule->record_account_id
                && $rule->anchor_id === $target->id->value && in_array($record->value, AuthorityEvidence::targets($rule->targets), true);
        }
        if ($rule->selector === 'Dynamic') {
            return $this->scope->isDirectChild(new RoleOwner('organization', CanonicalIdentifier::fromString($rule->anchor_id)), $target);
        }

        return in_array($target->id->value, AuthorityEvidence::targets($rule->targets), true);
    }

    /** @param Restriction $row */
    private function validate(object $row, CarbonImmutable $at): void
    {
        $targets = AuthorityEvidence::targets($row->targets);
        $anchor = $this->scope->resolve(CanonicalIdentifier::fromString($row->anchor_id));
        $governor = $this->scope->resolve(CanonicalIdentifier::fromString($row->governor_id));
        $context = $this->scope->resolve(CanonicalIdentifier::fromString($row->context_id));
        $home = $this->scope->accountContext(CanonicalIdentifier::fromString($row->subject_id));
        if (($home->id->value !== $context->id->value && ! $this->scope->isDirectChild($home, $context))
            || ($governor->id->value !== $context->id->value && ! $this->scope->isDirectChild($governor, $context))
            || ! $this->governs($governor, $anchor)
            || ! in_array($row->selector, ['Self', 'Selected', 'Snapshot', 'Dynamic'], true)
            || ($row->selector === 'Dynamic' ? ($targets !== [] || $anchor->type !== 'organization' || $anchor->id->value !== $governor->id->value) : $targets === [])
            || ($row->selector === 'Self' && $targets !== [$anchor->id->value])
            || ($row->ends_at !== null && (CarbonImmutable::parse($row->ends_at)->lte($at)
                || CarbonImmutable::parse($row->ends_at)->lte(CarbonImmutable::parse($row->starts_at))))) {
            throw new InvalidArgumentException('Restriction jurisdiction or selector unavailable.');
        }

        if ($row->record_family === 'session') {
            $key = DB::table('authorization_permissions')->where('id', $row->permission_id)->value('operation_key');
            if (! in_array($key, ['sessions.view_other', 'sessions.revoke_other', 'sessions.bulk_revoke'], true)
                || count(DB::table('normal_sessions as session')->join('account_session_identities as identity', 'session.identity_id', '=', 'identity.id')
                    ->where('identity.user_id', $row->record_account_id)->where('identity.business_id', $anchor->id->value)
                    ->whereIn('session.id', $targets)->sharedLock()->pluck('session.id')->all()) !== count($targets)) {
                throw new InvalidArgumentException('Record selector is unavailable.');
            }
        } else {
            foreach ($targets as $target) {
                if (! $this->governs($governor, $this->scope->resolve(CanonicalIdentifier::fromString($target)))) {
                    throw new InvalidArgumentException('Restriction target is outside jurisdiction.');
                }
            }
        }
        if (! DB::table('authorization_permissions')->where('id', $row->permission_id)
            ->whereJsonContains('applicability', $context->type)->sharedLock()->first(['id'])) {
            throw new InvalidArgumentException('Restriction Permission is unavailable.');
        }
        if ($row->parent_id !== null) {
            $this->validateException($row, $targets, $at);
        } elseif ($row->selector !== 'Dynamic') {
            /** @var list<Restriction> $children */
            $children = DB::table('authorization_restrictions')->where('parent_id', $row->id)
                ->whereIn('state', ['Scheduled', 'Active', 'Suspended'])->sharedLock()->get()->all();
            if ($this->fullyCovered($row, $targets, $children, $at)) {
                throw new InvalidArgumentException('Parent change would let its Exceptions neutralize it.');
            }
        }
    }

    private function governs(RoleOwner $governor, RoleOwner $target): bool
    {
        return $governor->id->value === $target->id->value || $this->scope->isDirectChild($governor, $target);
    }

    /** @param Restriction $row
     * @param  list<string>  $targets
     */
    private function validateException(object $row, array $targets, CarbonImmutable $at): void
    {
        $parent = $this->find($row->parent_id ?? throw new InvalidArgumentException('Parent unavailable.'));
        if ($parent->kind !== 'deny' || AuthorityLifecycle::terminal(AuthorityLifecycle::state($parent->state, $parent->starts_at, $parent->ends_at, $at))
            || $parent->subject_id !== $row->subject_id || $parent->permission_id !== $row->permission_id
            || $parent->context_id !== $row->context_id || $parent->governor_id !== $row->governor_id || $parent->anchor_id !== $row->anchor_id
            || $row->selector === 'Dynamic'
            || ($parent->record_family !== null && ($parent->record_family !== $row->record_family || $parent->record_account_id !== $row->record_account_id))) {
            throw new InvalidArgumentException('Exception does not match its Parent.');
        }
        $parentTargets = AuthorityEvidence::targets($parent->targets);
        if ($parent->selector === 'Dynamic') {
            $anchor = $this->scope->resolve(CanonicalIdentifier::fromString($parent->anchor_id));
            if ($row->record_family !== null || array_filter($targets, fn (string $id): bool => ! $this->scope->isDirectChild(
                $anchor, $this->scope->resolve(CanonicalIdentifier::fromString($id))
            )) !== []) {
                throw new InvalidArgumentException('Exception is outside the Parent boundary.');
            }

            return; // A finite selector cannot neutralize an eligible future-target boundary.
        }

        $covered = $row->record_family === null || $parent->record_family !== null ? $targets : [$row->anchor_id];
        if (array_diff($covered, $parentTargets) !== []) {
            throw new InvalidArgumentException('Exception is outside the Parent boundary.');
        }
        if ($row->record_family !== $parent->record_family) {
            return; // Separately bound record carve-outs cannot neutralize an entity-wide Deny.
        }
        /** @var list<Restriction> $siblings */
        $siblings = DB::table('authorization_restrictions')->where('parent_id', $parent->id)
            ->where('id', '<>', $row->id)->whereIn('state', ['Scheduled', 'Active', 'Suspended'])->sharedLock()->get()->all();
        $siblings[] = $row;
        if ($this->fullyCovered($parent, $parentTargets, $siblings, $at)) {
            throw new InvalidArgumentException('Exceptions cannot collectively neutralize their Parent.');
        }
    }

    /** @param Restriction $parent
     * @param  list<string>  $targets
     * @param  list<Restriction>  $children
     */
    private function fullyCovered(object $parent, array $targets, array $children, CarbonImmutable $at): bool
    {
        $begin = max($at, CarbonImmutable::parse($parent->starts_at));
        $end = $parent->ends_at === null ? null : CarbonImmutable::parse($parent->ends_at);
        usort($children, static function (object $a, object $b): int {
            /** @var Restriction $a */
            /** @var Restriction $b */
            return CarbonImmutable::parse($a->starts_at) <=> CarbonImmutable::parse($b->starts_at);
        });
        foreach ($targets as $target) {
            $cursor = $begin;
            foreach ($children as $child) {
                if ($child->record_family === $parent->record_family && in_array($target, AuthorityEvidence::targets($child->targets), true)
                    && CarbonImmutable::parse($child->starts_at)->lte($cursor)) {
                    if ($child->ends_at === null) {
                        continue 2;
                    }
                    $cursor = max($cursor, CarbonImmutable::parse($child->ends_at));
                    if ($end !== null && $cursor->gte($end)) {
                        continue 2;
                    }
                }
            }

            return false;
        }

        return true;
    }

    /** @param Restriction $before
     * @param  Restriction  $after
     */
    private function reconcileChildren(object $before, object $after, ?CanonicalIdentifier $actor, CarbonImmutable $at): void
    {
        /** @var list<Restriction> $children */
        $children = DB::table('authorization_restrictions')->where('parent_id', $after->id)
            ->whereIn('state', ['Scheduled', 'Active', 'Suspended'])->orderBy('id')->lockForUpdate()->get()->all();
        foreach ($children as $child) {
            if (AuthorityLifecycle::terminal($after->state)) {
                $effective = AuthorityLifecycle::state($child->state, $child->starts_at, $child->ends_at, $at);
                /** @var array{id: string, version: int, ...} $data */
                $data = get_object_vars($child);
                $data['state'] = $effective === 'Expired' ? 'Expired' : 'Terminated';
                $data['version']++;
                $this->persist($data, $actor, 'parent-terminal', 'Parent validity ended', $at);
            } else {
                $removed = array_diff(AuthorityEvidence::targets($before->targets), AuthorityEvidence::targets($after->targets));
                $coverage = $child->record_family !== null && $before->record_family === null && in_array($child->anchor_id, $removed, true)
                    ? [$child->anchor_id] : array_intersect(AuthorityEvidence::targets($child->targets), $removed);
                foreach ($coverage as $target) {
                    DB::table('authorization_restoration_blocks')->insertOrIgnore([
                        'authority_id' => $child->id, 'target_id' => $target, 'reason' => 'parent-target',
                    ]);
                }
            }
        }
    }

    /** @return Restriction */
    private function find(string $id, bool $lock = true): object
    {
        $query = DB::table('authorization_restrictions')->where('id', $id);
        /** @var Restriction|null $row */
        $row = ($lock ? $query->lockForUpdate() : $query)->first();

        return $row ?? throw new InvalidArgumentException('Restriction unavailable.');
    }

    /** @param list<CanonicalIdentifier> $members */
    private function encodedMembers(array $members): string
    {
        $ids = array_map(static fn (CanonicalIdentifier $id): string => $id->value, $members);
        sort($ids);
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Duplicate restriction target.');
        }

        return json_encode($ids, JSON_THROW_ON_ERROR);
    }

    /** @param array{id: string, version: int, ...} $data */
    private function persist(array $data, ?CanonicalIdentifier $actor, string $action, string $reason, CarbonImmutable $at): void
    {
        DB::table('authorization_restrictions')->where('id', $data['id'])->update($data);
        AuthorityEvidence::append($data['id'], $data['version'], $actor, $action, $reason, $data, $at);
    }
}
