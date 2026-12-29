<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Typed product metadata. It references supported capabilities but carries no
 * price, trial, entitlement value, permission or automatic grant.
 */
final readonly class CommercialProductDefinition
{
    /** @var list<string> */
    public array $moduleReferences;

    /** @var list<string> */
    public array $entitlementReferences;

    /** @var list<string> */
    public array $capacityReferences;

    /** @var list<string> */
    public array $compatibilityReferences;

    /** @var list<string> */
    public array $allowedAddonTypes;

    /** @param list<string> $moduleReferences
     * @param list<string> $entitlementReferences
     * @param list<string> $capacityReferences
     * @param list<string> $compatibilityReferences
     * @param list<string> $allowedAddonTypes
     */
    public function __construct(
        public CommercialSubscriptionFamily $family,
        array $moduleReferences,
        array $entitlementReferences,
        array $capacityReferences,
        array $compatibilityReferences,
        array $allowedAddonTypes,
    ) {
        $this->moduleReferences = self::identifiers($moduleReferences);
        $this->entitlementReferences = self::identifiers($entitlementReferences);
        $this->capacityReferences = self::identifiers($capacityReferences);
        $this->compatibilityReferences = self::identifiers($compatibilityReferences);
        $this->allowedAddonTypes = self::addonTypes($allowedAddonTypes);
    }

    /** @param array<string,mixed> $value */
    public static function fromArray(array $value): self
    {
        $keys = ['family', 'module_references', 'entitlement_references', 'capacity_references',
            'compatibility_references', 'allowed_addon_types'];
        if (array_is_list($value) || array_diff(array_keys($value), $keys) !== [] || count($value) !== count($keys)) {
            throw new InvalidArgumentException('Commercial product definition is unavailable.');
        }
        foreach (array_slice($keys, 1) as $key) {
            if (! is_array($value[$key] ?? null)) {
                throw new InvalidArgumentException('Commercial product definition is unavailable.');
            }
        }
        if (! is_string($value['family'] ?? null)
            || CommercialSubscriptionFamily::tryFrom($value['family']) === null) {
            throw new InvalidArgumentException('Commercial product family is unavailable.');
        }

        return new self(
            CommercialSubscriptionFamily::from($value['family']),
            $value['module_references'], $value['entitlement_references'], $value['capacity_references'],
            $value['compatibility_references'], $value['allowed_addon_types'],
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'family' => $this->family->value,
            'module_references' => $this->moduleReferences,
            'entitlement_references' => $this->entitlementReferences,
            'capacity_references' => $this->capacityReferences,
            'compatibility_references' => $this->compatibilityReferences,
            'allowed_addon_types' => $this->allowedAddonTypes,
        ];
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function identifiers(array $values): array
    {
        if (! array_is_list($values)) {
            throw new InvalidArgumentException('Commercial product references are unavailable.');
        }
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value) || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
                throw new InvalidArgumentException('Commercial product references are unavailable.');
            }
            $result[] = $value;
        }
        $result = array_values(array_unique($result));
        sort($result);

        return $result;
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function addonTypes(array $values): array
    {
        $result = self::identifiers($values);
        foreach ($result as $value) {
            if (CommercialAddonType::tryFrom($value) === null) {
                throw new InvalidArgumentException('Commercial product add-on compatibility is unavailable.');
            }
        }

        return $result;
    }
}
