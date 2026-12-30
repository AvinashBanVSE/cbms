<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Persists purchased add-on terms and the authoritative five-state lifecycle.
 * It intentionally does not resolve effective entitlements or perform billing.
 */
final readonly class CommercialPurchasedAddonStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function createPending(
        CommercialPurchasedAddonDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->assertCommercialAccount($definition->commercialAccountReference);
            $this->assertActivePublishedAddon($definition);
            $this->assertBaseSubscriptionBinding($definition, false);

            $this->lockIdentity($definition);
            $id = CanonicalIdentifier::generate();
            $snapshot = $this->definitionSnapshot($id->value, $definition, CommercialAddonState::PendingActivation, 1);
            $this->authority->verify('commercial_purchased_addons.create', $actor, [], $snapshot, $reason);
            DB::table('commercial_purchased_addons')->insert([
                'id' => $id->value,
                'base_subscription_id' => $definition->baseSubscription?->value,
                'independent_service_reference' => $definition->independentServiceReference,
                'addon_type' => $definition->type->value,
                'subject_reference' => $definition->subjectReference,
                'commercial_account_reference' => $definition->commercialAccountReference,
                'addon_reference' => $definition->addonReference,
                'addon_version' => $definition->addonVersion,
                'accepted_terms' => $definition->canonicalTerms(),
                'accepted_terms_fingerprint' => $definition->termsFingerprint(),
                'effective_from' => $definition->effectiveFrom,
                'effective_until' => $definition->effectiveUntil,
                'replaces_addon_id' => null,
                'state' => CommercialAddonState::PendingActivation->value,
                'revision' => 1,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->history($id->value, 1, null, CommercialAddonState::PendingActivation, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function scheduleRenewal(
        CommercialPurchasedAddonRenewalDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $replacement = $definition->replacement;
            $this->lockIdentity($replacement);
            $current = DB::table('commercial_purchased_addons')->where('id', $definition->currentAddon->value)
                ->lockForUpdate()->first();
            if ($current === null
                || $this->stringValue($this->rowValue($current, 'addon_type'), 'Purchased add-on type')
                    !== $replacement->type->value
                || $this->stringValue($this->rowValue($current, 'subject_reference'), 'Purchased add-on subject')
                    !== $replacement->subjectReference
                || $this->stringValue($this->rowValue($current, 'commercial_account_reference'), 'Commercial account')
                    !== $replacement->commercialAccountReference
                || $this->stringValue($this->rowValue($current, 'addon_reference'), 'Purchased add-on reference')
                    !== $replacement->addonReference
                || ! in_array($this->stringValue($this->rowValue($current, 'state'), 'Purchased add-on state'),
                    [CommercialAddonState::Active->value, CommercialAddonState::Suspended->value], true)) {
                throw new InvalidArgumentException('Purchased add-on is unavailable for renewal.');
            }
            $currentUntil = $this->rowValue($current, 'effective_until');
            if (! is_string($currentUntil)
                || $replacement->effectiveFrom < CarbonImmutable::parse($currentUntil)->toDateTimeImmutable()) {
                throw new InvalidArgumentException('Purchased add-on renewal would overlap the current term.');
            }
            $this->assertRenewalBinding($current, $replacement);
            $this->assertActivePublishedAddon($replacement);
            $this->assertBaseSubscriptionBinding($replacement, false);
            $id = CanonicalIdentifier::generate();
            $snapshot = $this->definitionSnapshot($id->value, $replacement, CommercialAddonState::PendingActivation, 1,
                $definition->currentAddon->value);
            $this->authority->verify('commercial_purchased_addons.renew', $actor, [
                'addon_id' => $definition->currentAddon->value,
                'state' => $this->stringValue($this->rowValue($current, 'state'), 'Purchased add-on state'),
            ], $snapshot, $reason);
            DB::table('commercial_purchased_addons')->insert([
                'id' => $id->value,
                'base_subscription_id' => $replacement->baseSubscription?->value,
                'independent_service_reference' => $replacement->independentServiceReference,
                'addon_type' => $replacement->type->value,
                'subject_reference' => $replacement->subjectReference,
                'commercial_account_reference' => $replacement->commercialAccountReference,
                'addon_reference' => $replacement->addonReference,
                'addon_version' => $replacement->addonVersion,
                'accepted_terms' => $replacement->canonicalTerms(),
                'accepted_terms_fingerprint' => $replacement->termsFingerprint(),
                'effective_from' => $replacement->effectiveFrom,
                'effective_until' => $replacement->effectiveUntil,
                'replaces_addon_id' => $definition->currentAddon->value,
                'state' => CommercialAddonState::PendingActivation->value,
                'revision' => 1,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->history($id->value, 1, null, CommercialAddonState::PendingActivation, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function transition(
        CanonicalIdentifier $addon,
        int $expectedRevision,
        CommercialAddonState $target,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($addon, $expectedRevision, $target, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('commercial_purchased_addons')->where('id', $addon->value)->lockForUpdate()->first();
            if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
                throw new InvalidArgumentException('Purchased add-on is unavailable for transition.');
            }
            $from = CommercialAddonState::from($this->stringValue($this->rowValue($row, 'state'), 'Purchased add-on state'));
            if (! $from->allowsTransitionTo($target)) {
                throw new InvalidArgumentException('Purchased add-on transition is unavailable.');
            }
            if ($target === CommercialAddonState::Active) {
                $this->assertBaseSubscriptionBinding($this->definitionFromRow($row), true);
            }
            if ($target === CommercialAddonState::Expired) {
                $until = $this->rowValue($row, 'effective_until');
                if (! is_string($until) || CarbonImmutable::now()->lt(CarbonImmutable::parse($until))) {
                    throw new InvalidArgumentException('Purchased add-on validity has not expired.');
                }
            }
            $next = $expectedRevision + 1;
            $after = $this->rowSnapshot($row, $target, $next);
            $before = $this->rowSnapshot($row, $from, $expectedRevision);
            $this->authority->verify('commercial_purchased_addons.transition', $actor, $before, $after, $reason);
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Purchased add-on identity');
            DB::table('commercial_purchased_addons')->where('id', $id)->update([
                'state' => $target->value,
                'revision' => $next,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'updated_at' => now(),
            ]);
            $this->history($id, $next, $from, $target, $actor, $reason, $after);

            return $next;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $addon): array
    {
        $row = DB::table('commercial_purchased_addons')->where('id', $addon->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Purchased add-on is unavailable.');
        }

        return $this->rowSnapshot($row,
            CommercialAddonState::from($this->stringValue($this->rowValue($row, 'state'), 'Purchased add-on state')),
            $this->integerValue($this->rowValue($row, 'revision')),
        );
    }

    private function assertActivePublishedAddon(CommercialPurchasedAddonDefinition $definition): void
    {
        $eligible = DB::table('commercial_catalogues as catalogues')
            ->join('commercial_catalogue_versions as versions', 'versions.catalogue_id', '=', 'catalogues.id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::AddonType->value)
            ->where('catalogues.stable_reference', $definition->addonReference)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.version', $definition->addonVersion)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->whereRaw("versions.definition->>'addon_type' = ?", [$definition->type->value])
            ->exists();
        if (! $eligible) {
            throw new InvalidArgumentException('Purchased add-on catalogue definition is not eligible.');
        }
    }

    private function assertCommercialAccount(string $reference): void
    {
        if (! DB::table('commercial_accounts')->where('stable_reference', $reference)->exists()) {
            throw new InvalidArgumentException('Commercial account is unavailable.');
        }
    }

    private function assertBaseSubscriptionBinding(
        CommercialPurchasedAddonDefinition $definition,
        bool $activation,
    ): void {
        if ($definition->baseSubscription === null) {
            return;
        }
        $query = DB::table('commercial_subscriptions')->where('id', $definition->baseSubscription->value);
        if ($activation) {
            $query->lockForUpdate();
        }
        $row = $query->first();
        if ($row === null
            || $this->stringValue($this->rowValue($row, 'subject_reference'), 'Subscription subject') !== $definition->subjectReference
            || $this->stringValue($this->rowValue($row, 'commercial_account_reference'), 'Commercial account')
                !== $definition->commercialAccountReference) {
            throw new InvalidArgumentException('Purchased add-on base subscription binding is unavailable.');
        }
        $state = CommercialSubscriptionState::from(
            $this->stringValue($this->rowValue($row, 'state'), 'Subscription state'),
        );
        $allowed = $activation
            ? [CommercialSubscriptionState::Trial, CommercialSubscriptionState::Active, CommercialSubscriptionState::GracePeriod]
            : [CommercialSubscriptionState::PendingActivation, CommercialSubscriptionState::Trial,
                CommercialSubscriptionState::Active, CommercialSubscriptionState::GracePeriod,
                CommercialSubscriptionState::Suspended];
        if (! in_array($state, $allowed, true)) {
            throw new InvalidArgumentException('Purchased add-on base subscription is not eligible.');
        }
        $this->assertProductCompatibility($row, $definition->type);
    }

    private function assertRenewalBinding(object $current, CommercialPurchasedAddonDefinition $replacement): void
    {
        $currentBase = $this->rowValue($current, 'base_subscription_id');
        $currentIndependent = $this->rowValue($current, 'independent_service_reference');
        if (($currentBase === null) !== ($replacement->baseSubscription === null)
            || ($currentIndependent === null) !== ($replacement->independentServiceReference === null)) {
            throw new InvalidArgumentException('Purchased add-on renewal binding is unavailable.');
        }
        if ($currentIndependent !== null && $currentIndependent !== $replacement->independentServiceReference) {
            throw new InvalidArgumentException('Purchased add-on renewal binding is unavailable.');
        }
    }

    private function assertProductCompatibility(object $subscription, CommercialAddonType $type): void
    {
        $definition = DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Product->value)
            ->where('catalogues.stable_reference', $this->stringValue(
                $this->rowValue($subscription, 'product_reference'), 'Subscription product reference',
            ))
            ->where('versions.version', $this->integerValue($this->rowValue($subscription, 'product_version')))
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->value('versions.definition');
        if (! is_string($definition)) {
            throw new InvalidArgumentException('Purchased add-on product compatibility is unavailable.');
        }
        try {
            $decoded = json_decode($definition, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Purchased add-on product compatibility is unavailable.', previous: $exception);
        }
        $allowed = is_array($decoded) ? ($decoded['allowed_addon_types'] ?? null) : null;
        if (! is_array($allowed) || ! in_array($type->value, $allowed, true)) {
            throw new InvalidArgumentException('Purchased add-on is incompatible with the base product.');
        }
    }

    private function definitionFromRow(object $row): CommercialPurchasedAddonDefinition
    {
        $terms = $this->decodeTerms($this->stringValue($this->rowValue($row, 'accepted_terms'), 'Purchased add-on terms'));
        $effectiveUntil = $this->rowValue($row, 'effective_until');
        $independentService = $this->rowValue($row, 'independent_service_reference');

        return new CommercialPurchasedAddonDefinition(
            CommercialAddonType::from($this->stringValue($this->rowValue($row, 'addon_type'), 'Purchased add-on type')),
            $this->stringValue($this->rowValue($row, 'subject_reference'), 'Purchased add-on subject'),
            $this->stringValue($this->rowValue($row, 'commercial_account_reference'), 'Commercial account'),
            $this->stringValue($this->rowValue($row, 'addon_reference'), 'Purchased add-on reference'),
            $this->integerValue($this->rowValue($row, 'addon_version')),
            $this->nullableIdentifier($this->rowValue($row, 'base_subscription_id')),
            $this->nullableString($independentService),
            $terms,
            new \DateTimeImmutable($this->stringValue($this->rowValue($row, 'effective_from'), 'Purchased add-on start')),
            $effectiveUntil === null ? null : new \DateTimeImmutable($this->stringValue($effectiveUntil, 'Purchased add-on end')),
        );
    }

    /** @return array<string,mixed> */
    private function definitionSnapshot(string $id, CommercialPurchasedAddonDefinition $definition,
        CommercialAddonState $state, int $revision, ?string $replacesAddonId = null): array
    {
        $snapshot = [
            'addon_id' => $id,
            'addon_type' => $definition->type->value,
            'subject_reference' => $definition->subjectReference,
            'commercial_account_reference' => $definition->commercialAccountReference,
            'addon_reference' => $definition->addonReference,
            'addon_version' => $definition->addonVersion,
            'base_subscription_id' => $definition->baseSubscription?->value,
            'independent_service_reference' => $definition->independentServiceReference,
            'accepted_terms_fingerprint' => $definition->termsFingerprint(),
            'effective_from' => $definition->effectiveFrom->format(DATE_ATOM),
            'effective_until' => $definition->effectiveUntil?->format(DATE_ATOM),
            'state' => $state->value,
            'revision' => $revision,
        ];
        if ($replacesAddonId !== null) {
            $snapshot['replaces_addon_id'] = $replacesAddonId;
        }

        return $snapshot;
    }

    /** @return array<string,mixed> */
    private function rowSnapshot(object $row, CommercialAddonState $state, int $revision): array
    {
        return [
            'addon_id' => $this->stringValue($this->rowValue($row, 'id'), 'Purchased add-on identity'),
            'addon_type' => $this->stringValue($this->rowValue($row, 'addon_type'), 'Purchased add-on type'),
            'subject_reference' => $this->stringValue($this->rowValue($row, 'subject_reference'), 'Purchased add-on subject'),
            'commercial_account_reference' => $this->stringValue($this->rowValue($row, 'commercial_account_reference'),
                'Commercial account'),
            'addon_reference' => $this->stringValue($this->rowValue($row, 'addon_reference'), 'Purchased add-on reference'),
            'addon_version' => $this->integerValue($this->rowValue($row, 'addon_version')),
            'base_subscription_id' => $this->rowValue($row, 'base_subscription_id'),
            'independent_service_reference' => $this->rowValue($row, 'independent_service_reference'),
            'replaces_addon_id' => $this->rowValue($row, 'replaces_addon_id'),
            'accepted_terms_fingerprint' => $this->stringValue($this->rowValue($row, 'accepted_terms_fingerprint'),
                'Purchased add-on terms fingerprint'),
            'state' => $state->value,
            'revision' => $revision,
        ];
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $addonId, int $revision, ?CommercialAddonState $from,
        CommercialAddonState $to, CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $encoded = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Purchased add-on history is unavailable.', previous: $exception);
        }
        DB::table('commercial_purchased_addon_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'addon_id' => $addonId,
            'revision' => $revision,
            'from_state' => $from?->value,
            'to_state' => $to->value,
            'actor_reference' => $actor->value,
            'reason' => $reason,
            'snapshot' => $encoded,
            'recorded_at' => now(),
        ]);
    }

    private function lockIdentity(CommercialPurchasedAddonDefinition $definition): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            'commercial-purchased-addon:'.$definition->subjectReference.':'.$definition->commercialAccountReference
                .':'.$definition->addonReference,
        ]);
    }

    /** @return array<string,mixed> */
    private function decodeTerms(string $value): array
    {
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Purchased add-on terms are unavailable.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Purchased add-on terms are unavailable.');
        }
        $result = [];
        foreach ($decoded as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Purchased add-on terms are unavailable.');
            }
            $result[$key] = $item;
        }

        return $result;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Purchased add-on reason is unavailable.');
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

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException('Purchased add-on service reference is unavailable.');
        }

        return $value;
    }

    private function nullableIdentifier(mixed $value): ?CanonicalIdentifier
    {
        return $value === null ? null : CanonicalIdentifier::fromString($this->stringValue($value,
            'Purchased add-on subscription identity'));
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
