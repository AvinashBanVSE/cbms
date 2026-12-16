<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Application\Security\SessionPolicy;
use App\Shared\Configuration\EffectiveSetting;
use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Internal persistence contract for SES.R018. The owning operation must revalidate
 * authority, proof, applicability, and the complete compatible policy in its
 * execution transaction. This store has no serving mutation entry point.
 */
final readonly class SessionSettings
{
    public function __construct(
        private AuthorityScope $scopes,
        private TypedConfiguration $configuration,
    ) {}

    /**
     * The ordered exact scopes and revisions describe the effective policy input,
     * including changed eligibility or governing bounds when the value is unchanged.
     *
     * @return array{setting: EffectiveSetting, sourceScope: string, revisions: array<string, int>}
     */
    public function read(string $key, CanonicalIdentifier $scope): array
    {
        return DB::transaction(function () use ($key, $scope): array {
            $this->lock($key);

            return $this->resolve($key, $this->chain($scope));
        });
    }

    /** The validator must observe the committed predecessor after acquiring the policy fence. */
    public static function serializePolicy(): void
    {
        SecurityChangeFence::acquire();
        if (DB::scalar('SHOW transaction_isolation') !== 'read committed') {
            throw new InvalidArgumentException('Configuration requires a current PostgreSQL snapshot.');
        }
    }

    /**
     * Resolve all registered session limits against one current governance state.
     * Admission and token adapters still own account applicability and enforcement.
     *
     * @return array<string, int>
     */
    public function readPolicy(CanonicalIdentifier $scope): array
    {
        return DB::transaction(function () use ($scope): array {
            self::serializePolicy();

            return $this->resolvePolicy($scope);
        });
    }

    /** @param callable(CanonicalIdentifier, array<string, int>): void $apply */
    public function assertAffectedPolicies(RoleOwner $target, callable $apply): void
    {
        self::serializePolicy();
        $apply($target->id, $this->resolvePolicy($target->id));
        if (in_array($target->type, ['main', 'organization'], true)) {
            $children = DB::table('business_entities')->where('state', 'Active');
            if ($target->type === 'organization') {
                $children->where('parent_organization_id', $target->id->value);
            }
            /** @var list<string> $ids */
            $ids = $children->orderBy('id')->sharedLock()->pluck('id')->all();
            foreach ($ids as $id) {
                $scope = CanonicalIdentifier::fromString($id);
                $apply($scope, $this->resolvePolicy($scope));
            }
        }
    }

    /** @return array<string, int> */
    private function resolvePolicy(CanonicalIdentifier $scope): array
    {
        $chain = $this->chain($scope);
        $limits = [];
        foreach ($this->configuration->definitions() as $definition) {
            if ($definition->owner !== 'security' || ! str_starts_with($definition->key, 'session.')) {
                continue;
            }
            $value = $this->resolve($definition->key, $chain)['setting']->value;
            if (! is_int($value)) {
                throw new InvalidArgumentException('Invalid effective session limit.');
            }
            $limits[$definition->key] = $value;
        }
        SessionPolicy::assertCompatibleDurations($limits['session.idle_minutes'], $limits['session.absolute_minutes']);

        return $limits;
    }

    /**
     * Internal read for the authorized writer. The policy fence protects absent rows as well as existing revisions.
     *
     * @return object{revision: int, definition_version: int, local_value: ?int, override_eligible: bool, locked_maximum: ?int}|null
     */
    public function current(string $key, RoleOwner $scope): ?object
    {
        self::serializePolicy();
        $this->sessionDefinition($key);

        return $this->latest($key, $scope);
    }

    /**
     * Append one full exact-scope revision within the owning execution attempt.
     * Null removes the local value. A revoked override may retain its old value,
     * but the resolver ignores it. Revision zero denotes an absent row.
     */
    public function append(
        string $key,
        CanonicalIdentifier $scope,
        int $expectedRevision,
        ?int $value,
        bool $eligible,
        ?int $lockedMaximum,
        CanonicalIdentifier $attempt,
    ): int {
        if (DB::transactionLevel() < 1 || ! DB::table('execution_attempts')->where([
            'id' => $attempt->value, 'owner' => 'security', 'context_key' => $scope->value, 'status' => 'pending',
        ])->sharedLock()->first(['id'])) {
            throw new InvalidArgumentException('Missing owning configuration attempt.');
        }

        self::serializePolicy();
        $definition = $this->sessionDefinition($key);
        $this->lock($key);
        $chain = $this->chain($scope);
        $target = array_pop($chain);
        $current = $this->latest($key, $target);
        if (($current->revision ?? 0) !== $expectedRevision || $expectedRevision === PHP_INT_MAX
            || ($current !== null && $current->definition_version !== $definition->version)) {
            throw new InvalidArgumentException('Stale configuration revision.');
        }

        $next = $expectedRevision + 1;
        $local = $value === null ? null : ['value' => $value, 'version' => $next];
        if ($target->type === 'main') {
            if ($lockedMaximum === null || $eligible) {
                throw new InvalidArgumentException('Invalid Main Portal bounds.');
            }
            $this->configuration->validateUpperBoundWrite($key, 'main', $lockedMaximum, local: $local);
        } else {
            $parent = $this->resolve($key, $chain)['setting'];
            if (! is_int($parent->value) || $lockedMaximum !== null || (! $eligible && $value !== null && $value !== $current?->local_value)) {
                throw new InvalidArgumentException('Invalid local override.');
            }
            if ($eligible && ($value !== $current?->local_value || ! ($current->override_eligible ?? false))) {
                $this->configuration->validateUpperBoundWrite(
                    $key,
                    $this->context($target),
                    $parent->value,
                    $parent,
                    $local,
                    true,
                );
            }
        }

        DB::table('session_setting_revisions')->insert([
            'scope_id' => $scope->value, 'scope_kind' => $target->type, 'setting_key' => $key,
            'revision' => $next, 'definition_version' => $definition->version, 'local_value' => $value,
            'override_eligible' => $eligible, 'locked_maximum' => $lockedMaximum,
            'attempt_id' => $attempt->value, 'recorded_at' => now(),
        ]);

        return $next;
    }

    public function governanceRoot(): RoleOwner
    {
        $main = DB::table('main_portal_identity as portal')
            ->join('installation_controls as control', 'control.target_id', '=', 'portal.target_id')
            ->where('control.state', 'installed')->sharedLock()->value('portal.id');
        if (! is_string($main)) {
            throw new InvalidArgumentException('Configuration governance unavailable.');
        }

        return new RoleOwner('main', CanonicalIdentifier::fromString($main));
    }

    /** @return non-empty-list<RoleOwner> */
    public function chain(CanonicalIdentifier $scope): array
    {
        $target = $this->scopes->resolve($scope);
        if ($target->type === 'main') {
            return [$target];
        }

        $root = $this->governanceRoot();
        if ($this->context($target) !== 'unit') {
            return [$root, $target];
        }

        $parent = DB::table('business_entities')->where('id', $scope->value)->sharedLock()->value('parent_organization_id');
        if (! is_string($parent)) {
            throw new InvalidArgumentException('Configuration governance unavailable.');
        }
        $organization = $this->scopes->resolve(CanonicalIdentifier::fromString($parent));
        if ($organization->type !== 'organization') {
            throw new InvalidArgumentException('Invalid configuration parent.');
        }

        return [$root, $organization, $target];
    }

    /**
     * @param  list<RoleOwner>  $chain
     * @return array{setting: EffectiveSetting, sourceScope: string, revisions: array<string, int>}
     */
    private function resolve(string $key, array $chain): array
    {
        $definition = $this->sessionDefinition($key);
        $effective = null;
        $revisions = [];
        $sourceScope = '';
        foreach ($chain as $scope) {
            $row = $this->latest($key, $scope);
            if ($row !== null && $row->definition_version !== $definition->version) {
                throw new InvalidArgumentException('Stale configuration definition.');
            }
            $revisions[$scope->id->value] = $row->revision ?? 0;
            $local = $row?->local_value === null ? null : ['value' => $row->local_value, 'version' => $row->revision];
            if ($effective === null) {
                if ($row?->locked_maximum === null) {
                    throw new InvalidArgumentException('Missing locked configuration bound.');
                }
                $effective = $this->configuration->validateUpperBoundWrite($key, 'main', $row->locked_maximum, local: $local);
            } else {
                $effective = $this->configuration->effectiveUpperBound(
                    $key,
                    $this->context($scope),
                    $effective,
                    $local,
                    $row->override_eligible ?? false,
                );
            }
            if ($effective->source !== 'inherited') {
                $sourceScope = $scope->id->value;
            }
        }

        if ($effective === null) {
            throw new InvalidArgumentException('Missing configuration governance.');
        }

        return ['setting' => $effective, 'sourceScope' => $sourceScope, 'revisions' => $revisions];
    }

    private function context(RoleOwner $scope): string
    {
        return in_array($scope->type, ['distributor', 'shop'], true) ? 'unit' : $scope->type;
    }

    /** @return object{revision: int, definition_version: int, local_value: ?int, override_eligible: bool, locked_maximum: ?int}|null */
    private function latest(string $key, RoleOwner $scope): ?object
    {
        /** @var object{revision: int, definition_version: int, local_value: ?int, override_eligible: bool, locked_maximum: ?int}|null $row */
        $row = DB::table('session_setting_revisions')->where([
            'setting_key' => $key, 'scope_id' => $scope->id->value, 'scope_kind' => $scope->type,
        ])->orderByDesc('revision')->first();

        return $row;
    }

    private function sessionDefinition(string $key): SettingDefinition
    {
        $definition = $this->configuration->definition($key);
        if ($definition->owner !== 'security' || ! str_starts_with($definition->key, 'session.')) {
            throw new InvalidArgumentException('Setting is outside the session policy store.');
        }

        return $definition;
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['session-setting:'.$key]);
    }
}
