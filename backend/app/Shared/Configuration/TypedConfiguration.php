<?php

declare(strict_types=1);

namespace App\Shared\Configuration;

use InvalidArgumentException;

/** Read-only default, eligible parent and authorized local-value resolution. Writes belong to GF-04A. */
final class TypedConfiguration
{
    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    public function register(SettingDefinition $definition): void
    {
        if (isset($this->definitions[$definition->key])) {
            throw new InvalidArgumentException('Duplicate setting definition.');
        }

        $this->definitions[$definition->key] = $definition;
    }

    public function definition(string $key): SettingDefinition
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException('Unregistered setting.');
    }

    /** @return list<SettingDefinition> */
    public function definitions(): array
    {
        return array_values($this->definitions);
    }

    /**
     * Resolve a registered security upper bound under SES.R018. The owner must
     * supply the current governing value and exact entity override eligibility.
     * The default is an initial value, so it never caps a Main Portal change.
     *
     * @param  array<string, mixed>|null  $local
     */
    public function validateUpperBoundWrite(
        string $key,
        string $context,
        int $lockedMaximum,
        ?EffectiveSetting $parent = null,
        ?array $local = null,
        bool $localOverrideEligible = false,
    ): EffectiveSetting {
        if ($lockedMaximum < 1 || ($context !== 'main' && $parent === null)
            || ($context === 'main' && $parent !== null)
            || ($context !== 'main' && $local !== null && ! $localOverrideEligible)) {
            throw new InvalidArgumentException('Invalid security policy scope.');
        }

        $effective = $this->resolve($key, $context, $parent, $local);
        if (! is_int($effective->value) || $effective->value < 1 || $effective->value > $lockedMaximum
            || ($parent !== null && (! is_int($parent->value) || $parent->value < 1
                || $parent->value > $lockedMaximum || $effective->value > $parent->value))) {
            throw new InvalidArgumentException('Invalid security policy bound.');
        }

        return $effective;
    }

    /**
     * Resolve a previously admitted value against today's governing policy.
     * The inherited value is already bounded by its governing context.
     *
     * @param  array<string, mixed>|null  $recorded
     */
    public function effectiveUpperBound(
        string $key,
        string $context,
        EffectiveSetting $governing,
        ?array $recorded,
        bool $eligible,
    ): EffectiveSetting {
        $inherited = $this->resolve($key, $context, $governing);
        if (! is_int($inherited->value) || $inherited->value < 1 || $context === 'main') {
            throw new InvalidArgumentException('Invalid governing upper bound.');
        }

        if (! $eligible || $recorded === null) {
            return $inherited;
        }

        $local = $this->resolve($key, $context, $governing, $recorded);
        if (! is_int($local->value) || $local->value < 1) {
            throw new InvalidArgumentException('Invalid recorded upper bound.');
        }

        return $local->value < $inherited->value ? $local : $inherited;
    }

    /**
     * Values here must come from a trusted, versioned owner-domain read. This method does not authorize or persist them.
     *
     * @phpstan-param array<string, mixed>|null $local
     */
    public function resolve(string $key, string $context, ?EffectiveSetting $parent = null, ?array $local = null): EffectiveSetting
    {
        $definition = $this->definition($key);
        if (in_array($context, $definition->contexts, true) === false) {
            throw new InvalidArgumentException('Setting is not applicable.');
        }

        $effective = new EffectiveSetting($key, $definition->default, 'default', $definition->version, $definition->version);
        if ($parent !== null) {
            if ($definition->inheritable === false || $parent->key !== $key || $parent->definitionVersion !== $definition->version) {
                throw new InvalidArgumentException('Invalid setting inheritance.');
            }
            $definition->validate($parent->value);
            $effective = new EffectiveSetting($key, $parent->value, 'inherited', $definition->version, $parent->valueVersion);
        }

        if ($local !== null) {
            if ($definition->overridable === false || array_key_exists('value', $local) === false || isset($local['version']) === false
                || is_int($local['version']) === false || $local['version'] < 1) {
                throw new InvalidArgumentException('Invalid setting override.');
            }
            $value = $definition->validate($local['value']);
            $effective = new EffectiveSetting($key, $value, 'override', $definition->version, $local['version']);
        }

        return $effective;
    }
}
