<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;
use JsonException;

/**
 * Immutable, non-serving catalogue contract. Definitions are structured data;
 * arbitrary scripts, formulas and executable callbacks are never accepted.
 */
final readonly class CommercialCatalogueDefinition
{
    /** @var array<string,mixed> */
    public array $definition;

    /** @param array<array-key,mixed> $definition */
    public function __construct(
        public CommercialCatalogueRecordType $recordType,
        public string $stableReference,
        public int $version,
        array $definition,
    ) {
        $definition = self::normalize($definition);
        self::identifier($stableReference, 'Commercial catalogue reference');
        if ($version < 1) {
            throw new InvalidArgumentException('Commercial catalogue definition is unavailable.');
        }
        self::assertStructured($definition);
        if ($recordType === CommercialCatalogueRecordType::BasePlanFamily) {
            CommercialBasePlanFamilyDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::Product) {
            $family = $definition['family'] ?? null;
            if (! is_string($family) || CommercialSubscriptionFamily::tryFrom($family) === null) {
                throw new InvalidArgumentException('Commercial catalogue subscription family is unavailable.');
            }
            CommercialProductDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::PriceBook) {
            CommercialPriceBookDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::CommercialPolicy) {
            CommercialPolicyDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::ProviderAgreement) {
            CommercialProviderAgreementDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::Capacity) {
            CommercialCapacityDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::AddonType) {
            $addonType = $definition['addon_type'] ?? null;
            if (! is_string($addonType) || CommercialAddonType::tryFrom($addonType) === null) {
                throw new InvalidArgumentException('Commercial catalogue add-on type is unavailable.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::Module) {
            CommercialModuleDefinition::fromArray($definition);
        }
        if ($recordType === CommercialCatalogueRecordType::Entitlement) {
            CommercialEntitlementDefinition::fromArray($definition);
        }
        $this->definition = $definition;
    }

    /** @return array{record_type:string,stable_reference:string,version:int,definition:array<string,mixed>} */
    public function toArray(): array
    {
        return [
            'record_type' => $this->recordType->value,
            'stable_reference' => $this->stableReference,
            'version' => $this->version,
            'definition' => $this->definition,
        ];
    }

    public function canonicalJson(): string
    {
        try {
            return json_encode($this->definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial catalogue definition is unavailable.', previous: $exception);
        }
    }

    /** @param array<array-key,mixed> $value */
    private static function assertStructured(array $value): void
    {
        foreach ($value as $key => $nested) {
            if (is_string($key) && preg_match('/(?:script|formula|expression|executable|callback|class|sql|query)/i', $key) === 1) {
                throw new InvalidArgumentException('Commercial catalogue definition contains executable content.');
            }
            if (is_object($nested) || is_resource($nested)) {
                throw new InvalidArgumentException('Commercial catalogue definition is unavailable.');
            }
            if (is_array($nested)) {
                self::assertStructured($nested);
            }
        }
    }

    /** @param array<array-key,mixed> $value
     * @return array<string,mixed>
     */
    private static function normalize(array $value): array
    {
        $normalized = [];
        foreach ($value as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Commercial catalogue definition is unavailable.');
            }
            if (is_array($nested) && ! array_is_list($nested)) {
                $nested = self::normalize($nested);
            }
            $normalized[$key] = $nested;
        }

        return $normalized;
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
