<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Execution\CapacityReservation;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Binds the existing AR-04 reservation ledger to an eligible commercial
 * subscription and a published product capacity definition.
 *
 * This class deliberately does not assign a commercial limit, create an
 * entitlement, or interpret an add-on value. Those values must come from the
 * published catalogue and a separately implemented measurement contract.
 */
final readonly class CommercialCapacityReservation
{
    public function __construct(private CapacityReservation $reservations) {}

    public function reserve(
        CanonicalIdentifier $subscription,
        string $capacityReference,
        string $subjectReference,
        string $attempt,
        int $seconds,
    ): string {
        return DB::transaction(function () use (
            $subscription,
            $capacityReference,
            $subjectReference,
            $attempt,
            $seconds,
        ): string {
            $capacity = $this->eligibleCapacity($subscription, $capacityReference, $subjectReference);

            return $this->reservations->reserve(
                $capacity->reservationReference,
                $subjectReference,
                $attempt,
                $seconds,
            );
        }, 3);
    }

    public function convert(
        CanonicalIdentifier $subscription,
        string $capacityReference,
        string $subjectReference,
        string $allocation,
        string $attempt,
    ): void {
        DB::transaction(function () use (
            $subscription,
            $capacityReference,
            $subjectReference,
            $allocation,
            $attempt,
        ): void {
            $capacity = $this->eligibleCapacity($subscription, $capacityReference, $subjectReference);
            $this->reservations->convert($capacity->reservationReference, $allocation, $attempt);
        }, 3);
    }

    private function eligibleCapacity(
        CanonicalIdentifier $subscription,
        string $capacityReference,
        string $subjectReference,
    ): CommercialCapacityDefinition {
        if ($capacityReference === '' || $subjectReference === '') {
            throw new InvalidArgumentException('Commercial capacity binding is unavailable.');
        }

        $row = DB::table('commercial_subscriptions')->where('id', $subscription->value)->lockForUpdate()->first();
        if ($row === null
            || $this->stringValue($this->rowValue($row, 'subject_reference'), 'Subscription subject') !== $subjectReference) {
            throw new InvalidArgumentException('Commercial capacity subscription binding is unavailable.');
        }
        $state = CommercialSubscriptionState::tryFrom($this->stringValue(
            $this->rowValue($row, 'state'),
            'Subscription state',
        ));
        if (! in_array($state, [
            CommercialSubscriptionState::Trial,
            CommercialSubscriptionState::Active,
            CommercialSubscriptionState::GracePeriod,
        ], true)) {
            throw new InvalidArgumentException('Commercial subscription is not eligible for capacity reservation.');
        }
        $this->assertCurrentTerm($row);

        $product = DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Product->value)
            ->where('catalogues.stable_reference', $this->stringValue(
                $this->rowValue($row, 'product_reference'),
                'Subscription product reference',
            ))
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.version', $this->integerValue($this->rowValue($row, 'product_version')))
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->value('versions.definition');
        if (! is_string($product)) {
            throw new InvalidArgumentException('Commercial subscription product is unavailable.');
        }
        try {
            $decoded = json_decode($product, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial subscription product is unavailable.', previous: $exception);
        }
        $productDefinition = is_array($decoded) ? CommercialProductDefinition::fromArray($decoded) : null;
        if ($productDefinition === null || ! in_array($capacityReference, $productDefinition->capacityReferences, true)) {
            throw new InvalidArgumentException('Commercial capacity is not included in the published product.');
        }

        $capacity = DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Capacity->value)
            ->where('catalogues.stable_reference', $capacityReference)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->orderByDesc('versions.version')
            ->value('versions.definition');
        if (! is_string($capacity)) {
            throw new InvalidArgumentException('Commercial capacity definition is unavailable.');
        }
        try {
            $decodedCapacity = json_decode($capacity, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial capacity definition is unavailable.', previous: $exception);
        }

        return CommercialCapacityDefinition::fromArray($this->mapValue($decodedCapacity,
            'Commercial capacity definition'));
    }

    private function assertCurrentTerm(object $row): void
    {
        $now = CarbonImmutable::now();
        $from = $this->dateValue($this->rowValue($row, 'effective_from'), 'Subscription effective start');
        $until = $this->rowValue($row, 'effective_until');
        if ($now->lt($from) || ($until !== null && $now->gte($this->dateValue($until, 'Subscription effective end')))) {
            throw new InvalidArgumentException('Commercial subscription term is not currently valid.');
        }
    }

    private function dateValue(mixed $value, string $label): CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException($label.' is unavailable.', previous: $exception);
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

    /** @return array<string,mixed> */
    private function mapValue(mixed $value, string $label): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException($label.' is unavailable.');
            }
            $result[$key] = $item;
        }

        return $result;
    }
}
