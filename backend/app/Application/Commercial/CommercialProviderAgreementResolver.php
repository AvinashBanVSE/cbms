<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Resolves one active, published agreement without executing commercial rules. */
final class CommercialProviderAgreementResolver
{
    public function resolve(
        string $providerReference,
        string $productReference,
        DateTimeImmutable $at,
    ): CommercialProviderAgreementSelection {
        $this->reference($providerReference, 'Commercial agreement provider reference');
        $this->reference($productReference, 'Commercial agreement product reference');
        $point = CarbonImmutable::instance($at);
        $matches = [];
        $rows = DB::table('commercial_catalogues as catalogues')
            ->join('commercial_catalogue_versions as versions', 'versions.catalogue_id', '=', 'catalogues.id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::ProviderAgreement->value)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->select(['catalogues.stable_reference', 'versions.version', 'versions.definition'])
            ->get();
        foreach ($rows as $row) {
            $agreement = $this->definition($this->stringValue($this->rowValue($row, 'definition')));
            if ($agreement->providerReference !== $providerReference
                || ($agreement->productReferences !== [] && ! in_array($productReference, $agreement->productReferences, true))) {
                continue;
            }
            $from = CarbonImmutable::instance($agreement->effectiveFrom);
            $until = $agreement->effectiveUntil === null ? null : CarbonImmutable::instance($agreement->effectiveUntil);
            if ($point->lt($from) || ($until !== null && ! $point->lt($until))) {
                continue;
            }
            $matches[] = [$row, $agreement];
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('Commercial provider agreement is missing or conflicting.');
        }

        [$row, $agreement] = $matches[0];

        return new CommercialProviderAgreementSelection(
            $this->stringValue($this->rowValue($row, 'stable_reference')),
            $this->integerValue($this->rowValue($row, 'version')),
            $agreement,
            $agreement->effectiveFrom,
            $agreement->effectiveUntil,
        );
    }

    private function definition(string $value): CommercialProviderAgreementDefinition
    {
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial provider agreement is unavailable.', previous: $exception);
        }
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Commercial provider agreement is unavailable.');
        }

        return CommercialProviderAgreementDefinition::fromArray($decoded);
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
            throw new InvalidArgumentException('Commercial provider agreement is unavailable.');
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

        throw new InvalidArgumentException('Commercial provider agreement version is unavailable.');
    }
}
