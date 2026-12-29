<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Typed commercial-policy identity and applicability references. It carries
 * no rate, formula, executable rule or production agreement value.
 */
final readonly class CommercialPolicyDefinition
{
    /** @var list<string> */
    public array $productReferences;

    /** @var list<string> */
    public array $providerAgreementReferences;

    /** @var list<string> */
    public array $eligibilityReferences;

    /** @var list<string> */
    public array $termReferences;

    /** @param array<array-key,mixed> $productReferences
     * @param  array<array-key,mixed>  $providerAgreementReferences
     * @param  array<array-key,mixed>  $eligibilityReferences
     * @param  array<array-key,mixed>  $termReferences
     */
    public function __construct(
        public CommercialPolicyModel $model,
        array $productReferences,
        array $providerAgreementReferences,
        array $eligibilityReferences,
        array $termReferences,
    ) {
        $this->productReferences = self::references($productReferences);
        $this->providerAgreementReferences = self::references($providerAgreementReferences);
        $this->eligibilityReferences = self::references($eligibilityReferences);
        $this->termReferences = self::references($termReferences);
    }

    /** @param array<array-key,mixed> $value */
    public static function fromArray(array $value): self
    {
        $keys = ['model', 'product_references', 'provider_agreement_references', 'eligibility_references', 'term_references'];
        if (array_diff(array_keys($value), $keys) !== [] || count($value) !== count($keys)) {
            throw new InvalidArgumentException('Commercial policy definition is unavailable.');
        }
        foreach (array_slice($keys, 1) as $key) {
            if (! is_array($value[$key] ?? null)) {
                throw new InvalidArgumentException('Commercial policy definition is unavailable.');
            }
        }
        if (! is_string($value['model'] ?? null)
            || CommercialPolicyModel::tryFrom($value['model']) === null) {
            throw new InvalidArgumentException('Commercial policy model is unavailable.');
        }

        return new self(
            CommercialPolicyModel::from($value['model']),
            $value['product_references'], $value['provider_agreement_references'],
            $value['eligibility_references'], $value['term_references'],
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'model' => $this->model->value,
            'product_references' => $this->productReferences,
            'provider_agreement_references' => $this->providerAgreementReferences,
            'eligibility_references' => $this->eligibilityReferences,
            'term_references' => $this->termReferences,
        ];
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function references(array $values): array
    {
        if (! array_is_list($values)) {
            throw new InvalidArgumentException('Commercial policy references are unavailable.');
        }
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value) || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
                throw new InvalidArgumentException('Commercial policy references are unavailable.');
            }
            $result[] = $value;
        }
        $result = array_values(array_unique($result));
        sort($result);

        return $result;
    }
}
