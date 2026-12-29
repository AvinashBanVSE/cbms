<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Structural price-book contract. Values are configuration data only; this
 * class never selects a price, activates a contract or performs a charge.
 */
final readonly class CommercialPriceBookDefinition
{
    /** @var list<array{price_reference:string,currency:string,amount_minor:int,billing_interval_reference:string,eligibility_reference:string,valid_from:string,valid_until:string}> */
    public array $prices;

    /** @param array<array-key,mixed> $prices */
    public function __construct(
        public string $productReference,
        public int $productVersion,
        public string $commercialContextReference,
        array $prices,
    ) {
        self::identifier($productReference, 'Commercial price book product reference');
        self::identifier($commercialContextReference, 'Commercial price book context reference');
        if ($productVersion < 1) {
            throw new InvalidArgumentException('Commercial price book product version is unavailable.');
        }
        if (! array_is_list($prices) || $prices === []) {
            throw new InvalidArgumentException('Commercial price book definition is unavailable.');
        }
        $normalized = [];
        foreach ($prices as $price) {
            if (! is_array($price)) {
                throw new InvalidArgumentException('Commercial price definition is unavailable.');
            }
            $normalized[] = self::price($price);
        }
        $references = array_column($normalized, 'price_reference');
        if (count($references) !== count(array_unique($references))) {
            throw new InvalidArgumentException('Commercial price book contains duplicate price identities.');
        }
        $this->prices = $normalized;
    }

    /** @param array<array-key,mixed> $value */
    public static function fromArray(array $value): self
    {
        $keys = ['product_reference', 'product_version', 'commercial_context_reference', 'prices'];
        if (array_is_list($value) || array_diff(array_keys($value), $keys) !== [] || count($value) !== count($keys)
            || ! is_string($value['product_reference'] ?? null) || ! is_int($value['product_version'] ?? null)
            || ! is_string($value['commercial_context_reference'] ?? null) || ! is_array($value['prices'] ?? null)) {
            throw new InvalidArgumentException('Commercial price book definition is unavailable.');
        }

        return new self($value['product_reference'], $value['product_version'], $value['commercial_context_reference'],
            $value['prices']);
    }

    /** @return array{product_reference:string,product_version:int,commercial_context_reference:string,prices:list<array<string,mixed>>} */
    public function toArray(): array
    {
        return [
            'product_reference' => $this->productReference,
            'product_version' => $this->productVersion,
            'commercial_context_reference' => $this->commercialContextReference,
            'prices' => $this->prices,
        ];
    }

    /** @param array<array-key,mixed> $price
     * @return array{price_reference:string,currency:string,amount_minor:int,billing_interval_reference:string,eligibility_reference:string,valid_from:string,valid_until:string}
     */
    private static function price(array $price): array
    {
        $keys = ['price_reference', 'currency', 'amount_minor', 'billing_interval_reference',
            'eligibility_reference', 'valid_from', 'valid_until'];
        if (array_is_list($price) || array_diff(array_keys($price), $keys) !== [] || count($price) !== count($keys)
            || ! is_string($price['price_reference'] ?? null) || ! is_string($price['currency'] ?? null)
            || ! is_int($price['amount_minor'] ?? null) || ! is_string($price['billing_interval_reference'] ?? null)
            || ! is_string($price['eligibility_reference'] ?? null) || ! is_string($price['valid_from'] ?? null)
            || ! is_string($price['valid_until'] ?? null)) {
            throw new InvalidArgumentException('Commercial price definition is unavailable.');
        }
        if ($price['currency'] !== 'INR' || $price['amount_minor'] < 0) {
            throw new InvalidArgumentException('Commercial price currency or amount is unavailable.');
        }
        foreach (['price_reference', 'billing_interval_reference', 'eligibility_reference'] as $key) {
            if (! is_string($price[$key] ?? null)
                || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $price[$key]) !== 1) {
                throw new InvalidArgumentException('Commercial price reference is unavailable.');
            }
        }
        try {
            $from = CarbonImmutable::parse($price['valid_from']);
            $until = CarbonImmutable::parse($price['valid_until']);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('Commercial price validity is unavailable.', previous: $exception);
        }
        if ($until->lessThanOrEqualTo($from)) {
            throw new InvalidArgumentException('Commercial price validity is unavailable.');
        }

        return [
            'price_reference' => $price['price_reference'], 'currency' => 'INR',
            'amount_minor' => $price['amount_minor'], 'billing_interval_reference' => $price['billing_interval_reference'],
            'eligibility_reference' => $price['eligibility_reference'],
            'valid_from' => $from->toIso8601String(), 'valid_until' => $until->toIso8601String(),
        ];
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
