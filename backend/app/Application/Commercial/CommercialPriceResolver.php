<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

final class CommercialPriceResolver
{
    public function resolve(
        string $productReference,
        int $productVersion,
        string $commercialContextReference,
        string $eligibilityReference,
        \DateTimeImmutable $at,
    ): CommercialPriceSelection {
        $this->reference($productReference, 'Commercial price product reference');
        $this->reference($commercialContextReference, 'Commercial price context reference');
        $this->reference($eligibilityReference, 'Commercial price eligibility reference');
        if ($productVersion < 1) {
            throw new InvalidArgumentException('Commercial price product version is unavailable.');
        }

        $productEligible = DB::table('commercial_catalogues as catalogues')
            ->join('commercial_catalogue_versions as versions', 'versions.catalogue_id', '=', 'catalogues.id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Product->value)
            ->where('catalogues.stable_reference', $productReference)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.version', $productVersion)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->exists();
        if (! $productEligible) {
            throw new InvalidArgumentException('Commercial price product is not eligible.');
        }

        $matches = [];
        $priceBooks = DB::table('commercial_catalogues as catalogues')
            ->join('commercial_catalogue_versions as versions', 'versions.catalogue_id', '=', 'catalogues.id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::PriceBook->value)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->select(['catalogues.stable_reference', 'versions.version', 'versions.definition'])
            ->get();
        foreach ($priceBooks as $row) {
            $definition = $this->priceBook($this->stringValue($this->rowValue($row, 'definition'),
                'Commercial price book definition'));
            if ($definition->productReference !== $productReference
                || $definition->productVersion !== $productVersion
                || $definition->commercialContextReference !== $commercialContextReference) {
                continue;
            }
            foreach ($definition->prices as $price) {
                if ($price['eligibility_reference'] !== $eligibilityReference) {
                    continue;
                }
                $validFrom = CarbonImmutable::parse($price['valid_from']);
                $validUntil = CarbonImmutable::parse($price['valid_until']);
                $point = CarbonImmutable::instance($at);
                if ($point->gte($validFrom) && $point->lt($validUntil)) {
                    $matches[] = [$row, $price, $validFrom, $validUntil];
                }
            }
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('Commercial price is missing or conflicting.');
        }

        [$row, $price, $validFrom, $validUntil] = $matches[0];

        return new CommercialPriceSelection(
            $productReference,
            $productVersion,
            $commercialContextReference,
            $price['price_reference'],
            $price['currency'],
            $price['amount_minor'],
            $price['billing_interval_reference'],
            $price['eligibility_reference'],
            $validFrom->toDateTimeImmutable(),
            $validUntil->toDateTimeImmutable(),
            $this->stringValue($this->rowValue($row, 'stable_reference'), 'Commercial price book reference'),
            $this->integerValue($this->rowValue($row, 'version')),
        );
    }

    private function priceBook(string $value): CommercialPriceBookDefinition
    {
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial price book definition is unavailable.', previous: $exception);
        }
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Commercial price book definition is unavailable.');
        }

        return CommercialPriceBookDefinition::fromArray($decoded);
    }

    private function reference(string $value, string $label): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    private function rowValue(object $row, string $field): mixed
    {
        return get_object_vars($row)[$field] ?? null;
    }

    private function stringValue(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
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

        return 0;
    }
}
