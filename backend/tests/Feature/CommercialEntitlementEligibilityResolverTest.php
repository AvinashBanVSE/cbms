<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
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
        $entitlementCatalogue = CanonicalIdentifier::fromString((string) DB::table('commercial_catalogues')
            ->where('stable_reference', 'feature.portal')->value('id'));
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
        $productCatalogue = CanonicalIdentifier::fromString((string) DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.entitled-plan')->value('id'));
        $catalogue->transitionCatalogue($productCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate entitled product');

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
