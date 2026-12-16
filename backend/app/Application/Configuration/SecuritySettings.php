<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\RoleOwner;
use App\Application\Security\MandatoryMfaPolicyResolver;
use App\Application\Security\PasswordPolicy;
use App\Application\Security\PasswordPolicyResolver;
use App\Application\Security\SetupSessionValidityResolver;
use App\Application\Security\TotpChallengePolicyResolver;
use App\Shared\Configuration\EffectiveSetting;
use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Internal non-session security revision store; serving mutation needs an owning authorized operation. */
final readonly class SecuritySettings implements MandatoryMfaPolicyResolver, PasswordPolicyResolver, SetupSessionValidityResolver, TotpChallengePolicyResolver
{
    public function __construct(private SessionSettings $sessions, private TypedConfiguration $configuration) {}

    /** @return array{setting: EffectiveSetting, sourceScope: string, revisions: array<string, int>} */
    public function read(string $key, CanonicalIdentifier $scope): array
    {
        return DB::transaction(function () use ($key, $scope): array {
            SessionSettings::serializePolicy();
            $this->definition($key);

            return $this->resolve($key, $this->sessions->chain($scope));
        });
    }

    /**
     * Read only setup keys for the first account, without admitting Drafts to ordinary authority resolution.
     *
     * @return array<string, EffectiveSetting>
     */
    public function draftSetup(CanonicalIdentifier $business): array
    {
        SessionSettings::serializePolicy();
        $kind = DB::table('business_entities')->where('id', $business->value)->where('state', 'Draft')
            ->where('version', 1)->sharedLock()->value('kind');
        if (! in_array($kind, ['provider', 'organization'], true)) {
            throw new InvalidArgumentException('Initial setup scope unavailable.');
        }
        $chain = [$this->sessions->governanceRoot(), new RoleOwner($kind, $business)];

        return [
            'credential.setup_mode' => $this->resolve('credential.setup_mode', $chain)['setting'],
            'credential.setup_channel' => $this->resolve('credential.setup_channel', $chain)['setting'],
        ];
    }

    /** @return array<string, bool|int|string> */
    public function readPolicy(CanonicalIdentifier $scope): array
    {
        return DB::transaction(function () use ($scope): array {
            SessionSettings::serializePolicy();
            $chain = $this->sessions->chain($scope);
            $context = $this->context($scope);
            $values = [];
            foreach ($this->configuration->definitions() as $definition) {
                if ($this->isOwned($definition)) {
                    if (! in_array($context, $definition->contexts, true)) {
                        continue;
                    }
                    $values[$definition->key] = $this->resolve($definition->key, $chain)['setting']->value;
                }
            }
            $minimum = $values['password.minimum'];
            $maximum = $values['password.maximum'];
            $history = $values['password.history'];
            $uppercase = $values['password.uppercase'];
            $lowercase = $values['password.lowercase'];
            $number = $values['password.number'];
            $special = $values['password.special'];
            if (! is_int($minimum) || ! is_int($maximum) || ! is_int($history)
                || ! is_bool($uppercase) || ! is_bool($lowercase) || ! is_bool($number) || ! is_bool($special)) {
                throw new InvalidArgumentException('Invalid security policy types.');
            }
            new PasswordPolicy($minimum, $maximum, $history, $uppercase, $lowercase, $number, $special);
            if (! ($values['login.email_enabled'] || $values['login.mobile_enabled'] || $values['login.username_enabled'])) {
                throw new InvalidArgumentException('No enabled login identifier.');
            }

            return $values;
        });
    }

    public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
    {
        $values = $this->readPolicy($scope);
        if (! is_int($values['password.minimum']) || ! is_int($values['password.maximum']) || ! is_int($values['password.history'])
            || ! is_bool($values['password.uppercase']) || ! is_bool($values['password.lowercase'])
            || ! is_bool($values['password.number']) || ! is_bool($values['password.special'])) {
            throw new InvalidArgumentException('Invalid security policy types.');
        }

        return new PasswordPolicy(
            $protectedOwner ? max(15, $values['password.minimum']) : $values['password.minimum'],
            $values['password.maximum'], $values['password.history'],
            $values['password.uppercase'], $values['password.lowercase'], $values['password.number'],
            $values['password.special'], $protectedOwner,
        );
    }

    /** @return array{email: bool, mobile: bool, username: bool} */
    public function loginOptions(CanonicalIdentifier $scope): array
    {
        $values = $this->readPolicy($scope);
        if (! is_bool($values['login.email_enabled']) || ! is_bool($values['login.mobile_enabled']) || ! is_bool($values['login.username_enabled'])) {
            throw new InvalidArgumentException('Invalid security policy types.');
        }

        return [
            'email' => $values['login.email_enabled'],
            'mobile' => $values['login.mobile_enabled'],
            'username' => $values['login.username_enabled'],
        ];
    }

    public function mandatoryMfa(CanonicalIdentifier $scope): bool
    {
        $value = $this->readPolicy($scope)['mfa.mandatory'];

        return is_bool($value) ? $value : throw new InvalidArgumentException('Invalid security policy types.');
    }

    public function minutes(CanonicalIdentifier $scope): int
    {
        $value = $this->read('credential.setup_session_minutes', $scope)['setting']->value;

        return is_int($value) ? $value : throw new InvalidArgumentException('Setup session validity governance unavailable.');
    }

    public function temporaryPasswordMinutes(CanonicalIdentifier $scope): int
    {
        $value = $this->read('credential.temporary_password_minutes', $scope)['setting']->value;

        return is_int($value) ? $value : throw new InvalidArgumentException('Temporary Password validity governance unavailable.');
    }

    public function policy(CanonicalIdentifier $scope): array
    {
        $session = $this->read('credential.setup_session_minutes', $scope);
        $temporary = $this->read('credential.temporary_password_minutes', $scope);
        if (! is_int($session['setting']->value) || ! is_int($temporary['setting']->value)) {
            throw new InvalidArgumentException('Initial credential validity governance unavailable.');
        }

        return [
            'sessionMinutes' => $session['setting']->value,
            'temporaryPasswordMinutes' => $temporary['setting']->value,
            'provenance' => [
                'setupSession' => ['sourceScope' => $session['sourceScope'], 'revisions' => $session['revisions'], 'valueVersion' => $session['setting']->valueVersion],
                'temporaryPassword' => ['sourceScope' => $temporary['sourceScope'], 'revisions' => $temporary['revisions'], 'valueVersion' => $temporary['setting']->valueVersion],
            ],
        ];
    }

    /** @return array{attempts:int, windowSeconds:int} */
    public function limits(CanonicalIdentifier $scope): array
    {
        $chain = $this->sessions->chain($scope);
        $main = $chain[0];
        if ($main->type !== 'main') {
            throw new InvalidArgumentException('TOTP challenge rate governance unavailable.');
        }
        $attempts = $this->read('mfa.challenge_attempts', $main->id)['setting']->value;
        $window = $this->read('mfa.challenge_window_seconds', $main->id)['setting']->value;
        if (! is_int($attempts) || ! is_int($window)) {
            throw new InvalidArgumentException('TOTP challenge rate governance unavailable.');
        }

        return ['attempts' => $attempts, 'windowSeconds' => $window];
    }

    /** Validate the complete effective non-session policy for every affected active scope. */
    public function assertAffectedPolicies(RoleOwner $target): void
    {
        SessionSettings::serializePolicy();
        $this->readPolicy($target->id);
        if (in_array($target->type, ['main', 'organization'], true)) {
            $children = DB::table('business_entities')->where('state', 'Active');
            if ($target->type === 'organization') {
                $children->where('parent_organization_id', $target->id->value);
            }
            /** @var list<string> $ids */
            $ids = $children->orderBy('id')->sharedLock()->pluck('id')->all();
            foreach ($ids as $id) {
                $this->readPolicy(CanonicalIdentifier::fromString($id));
            }
        }
    }

    /** @return object{revision:int, definition_version:int, local_value:?string, override_eligible:bool}|null */
    public function current(string $key, RoleOwner $scope): ?object
    {
        SessionSettings::serializePolicy();
        $this->definition($key);

        return $this->latest($key, $scope);
    }

    /**
     * Append only in a pending exact-scope security execution attempt. The owning writer
     * must authorize and validate every affected complete policy before committing.
     */
    public function append(
        string $key,
        CanonicalIdentifier $scope,
        int $expectedRevision,
        bool|int|string|null $value,
        bool $eligible,
        CanonicalIdentifier $attempt,
    ): int {
        if (DB::transactionLevel() < 1 || ! DB::table('execution_attempts')->where([
            'id' => $attempt->value, 'owner' => 'security', 'context_key' => $scope->value, 'status' => 'pending',
        ])->sharedLock()->first(['id'])) {
            throw new InvalidArgumentException('Missing owning configuration attempt.');
        }
        SessionSettings::serializePolicy();
        $definition = $this->definition($key);
        $chain = $this->sessions->chain($scope);
        $target = array_pop($chain);
        $context = in_array($target->type, ['distributor', 'shop'], true) ? 'unit' : $target->type;
        if (! in_array($context, $definition->contexts, true)) {
            throw new InvalidArgumentException('Setting is not applicable.');
        }
        $current = $this->latest($key, $target);
        if ($expectedRevision === PHP_INT_MAX || ($current->revision ?? 0) !== $expectedRevision
            || ($current !== null && $current->definition_version !== $definition->version)) {
            throw new InvalidArgumentException('Stale configuration revision.');
        }
        if ($value !== null) {
            $definition->validate($value);
        }
        if ($target->type === 'main') {
            if ($eligible) {
                throw new InvalidArgumentException('Main Portal override eligibility is invalid.');
            }
        } elseif ($value !== null && ! $eligible) {
            // Eligibility may be revoked while retaining a previously recorded override.
            if ($current === null || $current->local_value === null
                || $this->decode($current->local_value) !== $value) {
                throw new InvalidArgumentException('Ineligible configuration override.');
            }
        }
        DB::table('security_setting_revisions')->insert([
            'scope_id' => $scope->value, 'scope_kind' => $target->type, 'setting_key' => $key,
            'revision' => $expectedRevision + 1, 'definition_version' => $definition->version,
            'local_value' => $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR),
            'override_eligible' => $eligible, 'attempt_id' => $attempt->value, 'recorded_at' => now(),
        ]);

        return $expectedRevision + 1;
    }

    /** @param list<RoleOwner> $chain
     * @return array{setting: EffectiveSetting, sourceScope: string, revisions: array<string, int>}
     */
    private function resolve(string $key, array $chain): array
    {
        $definition = $this->definition($key);
        $effective = null;
        $source = '';
        $revisions = [];
        foreach ($chain as $scope) {
            $row = $this->latest($key, $scope);
            if ($scope->type === 'main' && $row === null) {
                throw new InvalidArgumentException('Missing security governance.');
            }
            if ($row !== null && $row->definition_version !== $definition->version) {
                throw new InvalidArgumentException('Stale security definition.');
            }
            $revisions[$scope->id->value] = $row->revision ?? 0;
            $local = $row?->local_value === null ? null : [
                'value' => $this->decode($row->local_value), 'version' => $row->revision,
            ];
            if ($scope->type !== 'main' && ! ($row->override_eligible ?? false)) {
                $local = null;
            }
            $context = in_array($scope->type, ['distributor', 'shop'], true) ? 'unit' : $scope->type;
            $next = $this->configuration->resolve($key, $context, $effective, $local);
            if ($effective !== null && $local !== null) {
                $next = $this->stricter($key, $effective, $next);
            }
            if ($next->source !== 'inherited') {
                $source = $scope->id->value;
            }
            $effective = $next;
        }
        if ($effective === null) {
            throw new InvalidArgumentException('Current security policy unavailable.');
        }

        return ['setting' => $effective, 'sourceScope' => $source, 'revisions' => $revisions];
    }

    private function stricter(string $key, EffectiveSetting $parent, EffectiveSetting $local): EffectiveSetting
    {
        $winner = match ($key) {
            'password.minimum', 'password.history' => $local->value >= $parent->value,
            'password.maximum' => $local->value <= $parent->value,
            'credential.temporary_password_minutes', 'credential.setup_session_minutes', 'mfa.challenge_attempts' => $local->value <= $parent->value,
            'mfa.challenge_window_seconds' => $local->value >= $parent->value,
            'password.uppercase', 'password.lowercase', 'password.number', 'password.special', 'mfa.mandatory' => $local->value || ! $parent->value,
            default => true,
        };

        return $winner ? $local : $parent;
    }

    private function decode(string $value): bool|int|string
    {
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        if (! is_bool($decoded) && ! is_int($decoded) && ! is_string($decoded)) {
            throw new InvalidArgumentException('Invalid recorded security value.');
        }

        return $decoded;
    }

    private function definition(string $key): SettingDefinition
    {
        $definition = $this->configuration->definition($key);
        if (! $this->isOwned($definition)) {
            throw new InvalidArgumentException('Setting is outside the non-session security store.');
        }

        return $definition;
    }

    private function isOwned(SettingDefinition $definition): bool
    {
        return $definition->owner === 'security'
            && in_array(explode('.', $definition->key)[0], ['password', 'login', 'mfa', 'credential'], true);
    }

    private function context(CanonicalIdentifier $scope): string
    {
        $chain = $this->sessions->chain($scope);
        $owner = $chain[array_key_last($chain)] ?? throw new InvalidArgumentException('Unknown security scope.');

        return in_array($owner->type, ['distributor', 'shop'], true) ? 'unit' : $owner->type;
    }

    /** @return object{revision:int, definition_version:int, local_value:?string, override_eligible:bool}|null */
    private function latest(string $key, RoleOwner $scope): ?object
    {
        /** @var object{revision:int, definition_version:int, local_value:?string, override_eligible:bool}|null $row */
        $row = DB::table('security_setting_revisions')->where([
            'setting_key' => $key, 'scope_id' => $scope->id->value, 'scope_kind' => $scope->type,
        ])->orderByDesc('revision')->first();

        return $row;
    }
}
