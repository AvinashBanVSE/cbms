<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialEntitlementEligibilityResolver;
use App\Application\Commercial\CommercialEntitlementEligibilityState;
use App\Application\Commercial\CommercialSubscriptionDefinition;
use App\Application\Commercial\CommercialSubscriptionFamily;
use App\Application\Commercial\CommercialSubscriptionState;
use App\Application\Commercial\CommercialSubscriptionStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommercialEntitlementEligibilityResolverTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_resolves_effective_entitlement_only_from_current_published_product_and_subscription(): void
    {
        [$actor, $subscription] = $this->subscriptionWithEntitlement();
        $resolved = (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal');

        self::assertSame(CommercialEntitlementEligibilityState::Effective, $resolved->state);
        self::assertSame('boolean', $resolved->definition?->valueType);
        self::assertSame(['catalogue:1', 'product:1'], $resolved->sources);
    }

    public function test_suspended_subscription_is_restricted_and_unlisted_entitlement_is_not_applicable(): void
    {
        [$actor, $subscription] = $this->subscriptionWithEntitlement();
        $store = new CommercialSubscriptionStore($this);
        $store->transition($subscription, 2, CommercialSubscriptionState::Suspended, $actor, 'suspend subscription');

        self::assertSame(CommercialEntitlementEligibilityState::Restricted,
            (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal')->state);
        self::assertSame(CommercialEntitlementEligibilityState::Missing,
            (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.missing')->state);
    }

    public function test_missing_subscription_and_empty_reference_fail_closed(): void
    {
        $resolver = new CommercialEntitlementEligibilityResolver;
        self::assertSame(CommercialEntitlementEligibilityState::Missing,
            $resolver->resolve(CanonicalIdentifier::generate(), 'feature.portal')->state);

        $this->expectExceptionMessage('Commercial entitlement reference is unavailable.');
        $resolver->resolve(CanonicalIdentifier::generate(), '');
    }

    public function test_subscription_outside_its_current_term_is_not_applicable(): void
    {
        [, $subscription] = $this->subscriptionWithEntitlement();
        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'effective_until' => now()->subMinute(),
        ]);

        $resolved = (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal');

        self::assertSame(CommercialEntitlementEligibilityState::NotApplicable, $resolved->state);
        self::assertSame(['catalogue:1'], $resolved->sources);
    }

    public function test_cancelled_subscription_has_no_entitlement_eligibility(): void
    {
        [$actor, $subscription] = $this->subscriptionWithEntitlement();
        (new CommercialSubscriptionStore($this))->transition($subscription, 2,
            CommercialSubscriptionState::Cancelled, $actor, 'cancel subscription');

        self::assertSame(CommercialEntitlementEligibilityState::NotApplicable,
            (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal')->state);
    }

    public function test_subscription_with_a_missing_published_product_is_missing_eligibility(): void
    {
        [, $subscription] = $this->subscriptionWithEntitlement();
        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'product_reference' => 'customer.missing-plan',
        ]);

        $resolved = (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal');

        self::assertSame(CommercialEntitlementEligibilityState::Missing, $resolved->state);
        self::assertSame('Subscription product is unavailable.', $resolved->reason);
    }

    public function test_pending_activation_subscription_has_no_entitlement_eligibility(): void
    {
        [, $subscription] = $this->subscriptionWithEntitlement();
        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'state' => CommercialSubscriptionState::PendingActivation->value,
        ]);

        $resolved = (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal');

        self::assertSame(CommercialEntitlementEligibilityState::NotApplicable, $resolved->state);
        self::assertSame('Subscription state has no entitlement eligibility.', $resolved->reason);
    }

    public function test_published_product_without_the_requested_entitlement_is_not_applicable(): void
    {
        [, $subscription] = $this->subscriptionWithEntitlement();
        $catalogueId = DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.entitled-plan')->value('id');
        DB::table('commercial_catalogue_versions')->where('catalogue_id', $catalogueId)->update([
            'definition' => json_encode([
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => [],
            ], JSON_THROW_ON_ERROR),
        ]);

        $resolved = (new CommercialEntitlementEligibilityResolver)->resolve($subscription, 'feature.portal');

        self::assertSame(CommercialEntitlementEligibilityState::NotApplicable, $resolved->state);
        self::assertSame('Entitlement is not included in the published product.', $resolved->reason);
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function subscriptionWithEntitlement(): array
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new CommercialCatalogueDefinitionStore($this);
        $entitlement = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Entitlement, 'feature.portal', 1,
            ['value_type' => 'boolean', 'unit' => 'enabled', 'context' => 'customer', 'composition' => 'boolean'],
        ), $actor, 'register entitlement');
        $catalogue->transitionVersion($entitlement, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish entitlement');
        $entitlementCatalogueValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'feature.portal')->value('id');
        self::assertIsString($entitlementCatalogueValue);
        $entitlementCatalogue = CanonicalIdentifier::fromString($entitlementCatalogueValue);
        $catalogue->transitionCatalogue($entitlementCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate entitlement');

        $product = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.entitled-plan', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => ['feature.portal'],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register entitled product');
        $catalogue->transitionVersion($product, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish entitled product');
        $productCatalogueValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.entitled-plan')->value('id');
        self::assertIsString($productCatalogueValue);
        $productCatalogue = CanonicalIdentifier::fromString($productCatalogueValue);
        $catalogue->transitionCatalogue($productCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate entitled product');

        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:entitled-1', 'main-portal:direct',
        ), $actor, 'register entitlement commercial account');

        $subscription = (new CommercialSubscriptionStore($this))->createPending(
            new CommercialSubscriptionDefinition(
                CommercialSubscriptionFamily::Customer, 'organization:entitled-1', 'commercial-account:entitled-1',
                'customer.entitled-plan', 1, ['terms_reference' => 'approved.terms.v1'],
                new DateTimeImmutable('2020-01-01T00:00:00+00:00'), new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
            ), $actor, 'create entitled subscription');
        (new CommercialSubscriptionStore($this))->transition($subscription, 1, CommercialSubscriptionState::Active,
            $actor, 'activate entitled subscription');

        return [$actor, $subscription];
    }
}
