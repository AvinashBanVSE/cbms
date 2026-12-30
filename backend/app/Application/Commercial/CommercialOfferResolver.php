<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Resolves the immutable Product/Price/Agreement/Policy offer boundary. */
final readonly class CommercialOfferResolver
{
    public function __construct(
        private CommercialPriceResolver $prices = new CommercialPriceResolver,
        private CommercialProviderAgreementResolver $agreements = new CommercialProviderAgreementResolver,
    ) {}

    public function resolve(
        string $providerReference,
        string $productReference,
        int $productVersion,
        string $commercialContextReference,
        string $eligibilityReference,
        string $termReference,
        DateTimeImmutable $at,
    ): CommercialOfferSelection {
        $this->reference($termReference, 'Commercial offer term reference');
        $price = $this->prices->resolve(
            $productReference, $productVersion, $commercialContextReference, $eligibilityReference, $at,
        );
        $agreement = $this->agreements->resolve($providerReference, $productReference, $at);
        $policy = $this->resolvePolicy($productReference, $agreement->agreementReference, $eligibilityReference,
            $termReference);

        return new CommercialOfferSelection(
            $price, $agreement, $policy['reference'], $policy['version'], $policy['definition'], $termReference,
        );
    }

    /** @return array{reference:string,version:int,definition:CommercialPolicyDefinition} */
    private function resolvePolicy(
        string $productReference,
        string $agreementReference,
        string $eligibilityReference,
        string $termReference,
    ): array {
        $matches = [];
        $rows = DB::table('commercial_catalogues as catalogues')
            ->join('commercial_catalogue_versions as versions', 'versions.catalogue_id', '=', 'catalogues.id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::CommercialPolicy->value)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->select(['catalogues.stable_reference', 'versions.version', 'versions.definition'])
            ->get();
        foreach ($rows as $row) {
            $definition = $this->definition($this->stringValue($this->rowValue($row, 'definition')));
            if (($definition->productReferences !== []
                    && ! in_array($productReference, $definition->productReferences, true))
                || ! in_array($agreementReference, $definition->providerAgreementReferences, true)
                || ($definition->eligibilityReferences !== []
                    && ! in_array($eligibilityReference, $definition->eligibilityReferences, true))
                || ! in_array($termReference, $definition->termReferences, true)) {
                continue;
            }
            $matches[] = [$row, $definition];
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('Commercial policy is missing or conflicting.');
        }
        [$row, $definition] = $matches[0];

        return [
            'reference' => $this->stringValue($this->rowValue($row, 'stable_reference')),
            'version' => $this->integerValue($this->rowValue($row, 'version')),
            'definition' => $definition,
        ];
    }

    private function definition(string $value): CommercialPolicyDefinition
    {
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial policy is unavailable.', previous: $exception);
        }
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Commercial policy is unavailable.');
        }

        return CommercialPolicyDefinition::fromArray($decoded);
    }

    private function reference(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    private function rowValue(object $row, string $field): mixed
    {
        return get_object_vars($row)[$field] ?? null;
    }

    private function stringValue(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException('Commercial policy is unavailable.');
        }

        return $value;
    }

    private function integerValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        throw new InvalidArgumentException('Commercial policy version is unavailable.');
    }
}
