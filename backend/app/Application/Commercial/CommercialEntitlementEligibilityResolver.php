<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Resolves the currently supported commercial eligibility boundary from
 * published catalogue data and one subscription. It deliberately does not
 * calculate values, usage, overrides or permissions.
 */
final class CommercialEntitlementEligibilityResolver
{
    public function resolve(
        CanonicalIdentifier $subscription,
        string $entitlementReference,
        ?CarbonImmutable $at = null,
    ): CommercialEntitlementEligibility {
        if ($entitlementReference === '') {
            throw new InvalidArgumentException('Commercial entitlement reference is unavailable.');
        }
        $when = $at ?? CarbonImmutable::now();
        $row = DB::table('commercial_subscriptions')->where('id', $subscription->value)->first();
        if ($row === null) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::Missing,
                null, $subscription, [], 'Subscription is unavailable.');
        }
        $catalogue = $this->publishedEntitlement($entitlementReference);
        if ($catalogue === null) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::Missing,
                null, $subscription, [], 'Entitlement catalogue is unavailable.');
        }
        [$entitlement, $entitlementVersion] = $catalogue;
        $state = CommercialSubscriptionState::tryFrom($this->stringValue($this->rowValue($row, 'state'), 'Subscription state'));
        if ($state === null) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::Missing,
                $entitlement, $subscription, [], 'Subscription state is unavailable.');
        }
        if (! $this->termContains($row, $when)) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::NotApplicable,
                $entitlement, $subscription, ['catalogue:'.$entitlementVersion], 'Subscription term is not valid.');
        }
        if (in_array($state, [CommercialSubscriptionState::PendingActivation,
            CommercialSubscriptionState::Cancelled, CommercialSubscriptionState::Expired], true)) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::NotApplicable,
                $entitlement, $subscription, ['catalogue:'.$entitlementVersion], 'Subscription state has no entitlement eligibility.');
        }
        if ($state === CommercialSubscriptionState::Suspended) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::Restricted,
                $entitlement, $subscription, ['catalogue:'.$entitlementVersion], 'Suspended subscription restrictions apply.');
        }

        $product = $this->publishedProduct($row);
        if ($product === null) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::Missing,
                $entitlement, $subscription, ['catalogue:'.$entitlementVersion], 'Subscription product is unavailable.');
        }
        [$productDefinition, $productVersion] = $product;
        if (! in_array($entitlementReference, $productDefinition->entitlementReferences, true)) {
            return $this->result($entitlementReference, CommercialEntitlementEligibilityState::NotApplicable,
                $entitlement, $subscription,
                ['catalogue:'.$entitlementVersion, 'product:'.$productVersion],
                'Entitlement is not included in the published product.');
        }

        return $this->result($entitlementReference, CommercialEntitlementEligibilityState::Effective,
            $entitlement, $subscription,
            ['catalogue:'.$entitlementVersion, 'product:'.$productVersion],
            'Published product and current subscription are eligible.');
    }

    /** @return array{CommercialEntitlementDefinition,string}|null */
    private function publishedEntitlement(string $reference): ?array
    {
        $definition = DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Entitlement->value)
            ->where('catalogues.stable_reference', $reference)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->orderByDesc('versions.version')
            ->select(['versions.definition', 'versions.version'])
            ->first();
        if ($definition === null || ! is_string($definition->definition)) {
            return null;
        }
        try {
            $decoded = json_decode($definition->definition, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Entitlement catalogue is unavailable.', previous: $exception);
        }

        return [CommercialEntitlementDefinition::fromArray($this->mapValue($decoded,
            'Entitlement catalogue')), (string) $this->integerValue($definition->version)];
    }

    /** @return array{CommercialProductDefinition,string}|null */
    private function publishedProduct(object $subscription): ?array
    {
        $definition = DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Product->value)
            ->where('catalogues.stable_reference', $this->stringValue(
                $this->rowValue($subscription, 'product_reference'), 'Subscription product reference',
            ))
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.version', $this->integerValue($this->rowValue($subscription, 'product_version')))
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->select(['versions.definition', 'versions.version'])
            ->first();
        if ($definition === null || ! is_string($definition->definition)) {
            return null;
        }
        try {
            $decoded = json_decode($definition->definition, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Subscription product is unavailable.', previous: $exception);
        }

        return [CommercialProductDefinition::fromArray($this->mapValue($decoded,
            'Subscription product')), (string) $this->integerValue($definition->version)];
    }

    private function termContains(object $row, CarbonImmutable $when): bool
    {
        $from = $this->dateValue($this->rowValue($row, 'effective_from'), 'Subscription effective start');
        $until = $this->rowValue($row, 'effective_until');

        return ! $when->lt($from)
            && ($until === null || $when->lt($this->dateValue($until, 'Subscription effective end')));
    }

    /** @param list<string> $sources */
    private function result(
        string $reference,
        CommercialEntitlementEligibilityState $state,
        ?CommercialEntitlementDefinition $definition,
        CanonicalIdentifier $subscription,
        array $sources,
        string $reason,
    ): CommercialEntitlementEligibility {
        return new CommercialEntitlementEligibility($reference, $state, $definition, $subscription, $sources, $reason);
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
