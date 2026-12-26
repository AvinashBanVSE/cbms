<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Configuration\EffectiveSetting;
use App\Shared\Configuration\TypedConfiguration;
use InvalidArgumentException;

/** Source-linked entries for the exact applicable context, derived from the single setting registry. */
final readonly class InitializationInventory
{
    private TypedConfiguration $configuration;

    private OperationRegistry $operations;

    public function __construct(TypedConfiguration $configuration, OperationRegistry $operations)
    {
        $this->configuration = $configuration;
        $this->operations = $operations;
    }

    /**
     * @param  array<string, EffectiveSetting>  $effectiveValues
     * @return list<array<string, bool|int|string|null>>
     */
    public function settings(string $context, array $effectiveValues = []): array
    {
        $entries = [];
        foreach ($this->configuration->definitions() as $definition) {
            if (in_array($context, $definition->contexts, true) === false) {
                continue;
            }
            $effective = $effectiveValues[$definition->key] ?? $this->configuration->resolve($definition->key, $context);
            if ($effective->key !== $definition->key || $effective->definitionVersion !== $definition->version) {
                throw new InvalidArgumentException('Stale inventory setting.');
            }
            $definition->validate($effective->value);
            $entries[] = [
                'key' => $definition->key, 'owner' => $definition->owner, 'source' => $definition->source,
                'type' => $definition->type, 'default' => $definition->default,
                'effective' => $effective->value, 'effectiveSource' => $effective->source,
                'definitionVersion' => $definition->version, 'valueVersion' => $effective->valueVersion,
                'inheritable' => $definition->inheritable, 'overridable' => $definition->overridable,
                'minimum' => $definition->minimum, 'maximum' => $definition->maximum,
                'initialCategory' => $definition->initialCategory,
                'authority' => $definition->authority, 'acceptance' => $definition->acceptance,
            ];
        }

        return $entries;
    }

    public function validateCurrent(string $key, EffectiveSetting $effective): void
    {
        $definition = $this->configuration->definition($key);
        if ($effective->key !== $key || $effective->definitionVersion !== $definition->version || $effective->valueVersion < 1) {
            throw new InvalidArgumentException('Stale inventory setting.');
        }
        $definition->validate($effective->value);
    }

    /**
     * @param  callable(string): EffectiveSetting  $readCurrent
     * @return array<string, EffectiveSetting>
     */
    public function currentPrerequisites(string $operation, string $context, callable $readCurrent): array
    {
        $values = [];
        foreach ($this->requiredBefore($operation, $context) as $key) {
            $value = $readCurrent($key);
            $this->validateCurrent($key, $value);
            $values[$key] = $value;
        }

        return $values;
    }

    /**
     * Project exact registered prerequisites without turning the inventory into an
     * authorization or execution engine. Invalid or unavailable current facts are
     * represented as unavailable and keep the dependent operation fail-closed.
     *
     * @param  callable(string): EffectiveSetting  $readCurrent
     * @return array{operation:string, context:string, state:string, prerequisites:list<array{key:string, state:string, definitionVersion:int, valueVersion:?int}>}
     */
    public function prerequisiteProjection(string $operation, string $context, callable $readCurrent): array
    {
        $registered = $this->operations->get($operation, $context);
        $prerequisites = [];
        $satisfied = true;
        foreach ($registered->requiredSettings as $key) {
            $state = 'resolved';
            $valueVersion = null;
            try {
                $current = $readCurrent($key);
                $this->validateCurrent($key, $current);
                $valueVersion = $current->valueVersion;
            } catch (InvalidArgumentException) {
                $state = 'unavailable';
                $satisfied = false;
            }
            $prerequisites[] = [
                'key' => $key,
                'state' => $state,
                'definitionVersion' => $this->configuration->definition($key)->version,
                'valueVersion' => $valueVersion,
            ];
        }

        return [
            'operation' => $registered->key,
            'context' => $context,
            'state' => $satisfied ? 'satisfied' : 'unsatisfied',
            'prerequisites' => $prerequisites,
        ];
    }

    /** @return list<string> The exact registered setting dependencies; not an authorization result. */
    public function requiredBefore(string $operation, string $context): array
    {
        return $this->operations->get($operation, $context)->requiredSettings;
    }

    /**
     * Source-linked registered operation metadata for the exact context.
     * This is not an authorization, readiness or execution result.
     *
     * @return list<array{key:string, owner:string, source:string, contexts:list<string>, requiredSettings:list<string>, authoritySource:string, recordFamily:?string}>
     */
    public function operations(string $context): array
    {
        return array_map(static fn (RegisteredOperation $operation): array => [
            'key' => $operation->key,
            'owner' => $operation->owner,
            'source' => $operation->source,
            'contexts' => $operation->contexts,
            'requiredSettings' => $operation->requiredSettings,
            'authoritySource' => $operation->authoritySource,
            'recordFamily' => $operation->recordFamily,
        ], $this->operations->forContext($context));
    }
}
