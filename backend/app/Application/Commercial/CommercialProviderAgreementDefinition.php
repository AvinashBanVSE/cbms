<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Structured, versioned Provider Agreement terms. It carries applicability,
 * responsibility and effective-period references only; it never contains an
 * executable pricing rule or an ungoverned production rate.
 */
final readonly class CommercialProviderAgreementDefinition
{
    /** @var list<string> */
    public array $productReferences;

    /** @var list<string> */
    public array $termReferences;

    /** @param array<array-key,mixed> $productReferences
     * @param  array<array-key,mixed>  $termReferences
     */
    public function __construct(
        public string $providerReference,
        public CommercialPolicyModel $model,
        array $productReferences,
        array $termReferences,
        public string $sellerReference,
        public string $issuerReference,
        public string $collectorReference,
        public string $beneficiaryReference,
        public string $currency,
        public DateTimeImmutable $effectiveFrom,
        public ?DateTimeImmutable $effectiveUntil,
    ) {
        self::identifier($providerReference, 'Commercial agreement provider reference');
        self::identifier($sellerReference, 'Commercial agreement seller reference');
        self::identifier($issuerReference, 'Commercial agreement issuer reference');
        self::identifier($collectorReference, 'Commercial agreement collector reference');
        self::identifier($beneficiaryReference, 'Commercial agreement beneficiary reference');
        if ($currency !== 'INR' || ($effectiveUntil !== null && $effectiveUntil <= $effectiveFrom)) {
            throw new InvalidArgumentException('Commercial agreement terms are unavailable.');
        }
        $this->productReferences = self::references($productReferences, 'Commercial agreement product references');
        $this->termReferences = self::references($termReferences, 'Commercial agreement term references');
    }

    /** @param array<array-key,mixed> $value */
    public static function fromArray(array $value): self
    {
        $keys = [
            'provider_reference', 'model', 'product_references', 'term_references', 'seller_reference',
            'issuer_reference', 'collector_reference', 'beneficiary_reference', 'currency',
            'effective_from', 'effective_until',
        ];
        if (array_diff(array_keys($value), $keys) !== [] || count($value) !== count($keys)
            || ! is_string($value['provider_reference'] ?? null)
            || ! is_string($value['model'] ?? null)
            || CommercialPolicyModel::tryFrom($value['model']) === null
            || ! is_array($value['product_references'] ?? null)
            || ! is_array($value['term_references'] ?? null)
            || ! is_string($value['seller_reference'] ?? null)
            || ! is_string($value['issuer_reference'] ?? null)
            || ! is_string($value['collector_reference'] ?? null)
            || ! is_string($value['beneficiary_reference'] ?? null)
            || ! is_string($value['currency'] ?? null)
            || ! is_string($value['effective_from'] ?? null)
            || ($value['effective_until'] ?? null) !== null && ! is_string($value['effective_until'])) {
            throw new InvalidArgumentException('Commercial agreement definition is unavailable.');
        }

        $effectiveUntil = $value['effective_until'] === null
            ? null : self::requiredString($value['effective_until'], 'Commercial agreement end');

        return new self(
            $value['provider_reference'], CommercialPolicyModel::from($value['model']),
            $value['product_references'], $value['term_references'], $value['seller_reference'],
            $value['issuer_reference'], $value['collector_reference'], $value['beneficiary_reference'],
            $value['currency'], self::date(self::requiredString($value['effective_from'], 'Commercial agreement start'),
                'Commercial agreement start'),
            $effectiveUntil === null ? null : self::date($effectiveUntil, 'Commercial agreement end'),
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'provider_reference' => $this->providerReference,
            'model' => $this->model->value,
            'product_references' => $this->productReferences,
            'term_references' => $this->termReferences,
            'seller_reference' => $this->sellerReference,
            'issuer_reference' => $this->issuerReference,
            'collector_reference' => $this->collectorReference,
            'beneficiary_reference' => $this->beneficiaryReference,
            'currency' => $this->currency,
            'effective_from' => CarbonImmutable::instance($this->effectiveFrom)->toIso8601String(),
            'effective_until' => $this->effectiveUntil === null
                ? null : CarbonImmutable::instance($this->effectiveUntil)->toIso8601String(),
        ];
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function references(array $values, string $label): array
    {
        if (! array_is_list($values)) {
            throw new InvalidArgumentException($label.' are unavailable.');
        }
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException($label.' are unavailable.');
            }
            self::identifier($value, $label);
            $result[] = $value;
        }
        $result = array_values(array_unique($result));
        sort($result);

        return $result;
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    private static function date(string $value, string $label): DateTimeImmutable
    {
        try {
            return CarbonImmutable::parse($value)->toDateTimeImmutable();
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException($label.' is unavailable.', previous: $exception);
        }
    }

    private static function requiredString(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }
}
