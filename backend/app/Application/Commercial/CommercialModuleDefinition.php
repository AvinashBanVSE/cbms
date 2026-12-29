<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Development-controlled module identity and explicit resource/action bindings. */
final readonly class CommercialModuleDefinition
{
    /** @var list<string> */
    public array $supportedEntityTypes;

    /** @var list<string> */
    public array $resources;

    /** @var list<string> */
    public array $actions;

    /** @var list<array{resource:string,action:string}> */
    public array $bindings;

    /** @param array<array-key,mixed> $supportedEntityTypes
     * @param  array<array-key,mixed>  $resources
     * @param  array<array-key,mixed>  $actions
     * @param  array<array-key,mixed>  $bindings
     */
    public function __construct(
        public CanonicalIdentifier $moduleId,
        array $supportedEntityTypes,
        array $resources,
        array $actions,
        array $bindings,
    ) {
        $this->supportedEntityTypes = self::identifiers($supportedEntityTypes, true);
        $this->resources = self::identifiers($resources);
        $this->actions = self::identifiers($actions);
        $this->bindings = self::bindings($bindings, $this->resources, $this->actions);
    }

    /** @param array<array-key,mixed> $value */
    public static function fromArray(array $value): self
    {
        if (array_is_list($value)
            || array_diff(array_keys($value), ['module_id', 'supported_entity_types', 'resources', 'actions', 'bindings']) !== []
            || count($value) !== 5
            || ! is_string($value['module_id'] ?? null)
            || ! is_array($value['supported_entity_types'] ?? null)
            || ! is_array($value['resources'] ?? null)
            || ! is_array($value['actions'] ?? null)
            || ! is_array($value['bindings'] ?? null)) {
            throw new InvalidArgumentException('Commercial module definition is unavailable.');
        }

        return new self(
            CanonicalIdentifier::fromString($value['module_id']),
            $value['supported_entity_types'], $value['resources'], $value['actions'], $value['bindings'],
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'module_id' => $this->moduleId->value,
            'supported_entity_types' => $this->supportedEntityTypes,
            'resources' => $this->resources,
            'actions' => $this->actions,
            'bindings' => $this->bindings,
        ];
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function identifiers(array $values, bool $requireOne = false): array
    {
        if (! array_is_list($values) || ($requireOne && $values === [])) {
            throw new InvalidArgumentException('Commercial module identifiers are unavailable.');
        }
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value) || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
                throw new InvalidArgumentException('Commercial module identifiers are unavailable.');
            }
            $result[] = $value;
        }
        $result = array_values(array_unique($result));
        sort($result);
        if ($requireOne && $result === []) {
            throw new InvalidArgumentException('Commercial module identifiers are unavailable.');
        }

        return $result;
    }

    /** @param array<array-key,mixed> $bindings
     * @param  list<string>  $resources
     * @param  list<string>  $actions
     * @return list<array{resource:string,action:string}>
     */
    private static function bindings(array $bindings, array $resources, array $actions): array
    {
        if (! array_is_list($bindings)) {
            throw new InvalidArgumentException('Commercial module resource-action bindings are unavailable.');
        }
        $result = [];
        foreach ($bindings as $binding) {
            if (! is_array($binding) || array_is_list($binding)
                || array_diff(array_keys($binding), ['resource', 'action']) !== [] || count($binding) !== 2
                || ! is_string($binding['resource'] ?? null) || ! is_string($binding['action'] ?? null)
                || ! in_array($binding['resource'], $resources, true) || ! in_array($binding['action'], $actions, true)) {
                throw new InvalidArgumentException('Commercial module resource-action bindings are unavailable.');
            }
            $result[] = ['resource' => $binding['resource'], 'action' => $binding['action']];
        }
        usort($result, static fn (array $left, array $right): int => [$left['resource'], $left['action']] <=> [$right['resource'], $right['action']]);

        return $result;
    }
}
