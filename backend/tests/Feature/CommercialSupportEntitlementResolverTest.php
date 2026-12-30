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
use App\Application\Commercial\CommercialEntitlementEligibilityState;
use App\Application\Commercial\CommercialSubscriptionDefinition;
use App\Application\Commercial\CommercialSubscriptionFamily;
use App\Application\Commercial\CommercialSubscriptionState;
use App\Application\Commercial\CommercialSubscriptionStore;
use App\Application\Commercial\CommercialSupportEntitlementResolver;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommercialSupportEntitlementResolverTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_allows_premium_support_only_for_an_effective_registered_entitlement(): void
    {
        [$actor, $subscription] = $this->subscriptionWithEntitlement();

        $decision = (new CommercialSupportEntitlementResolver)->resolve($subscription, 'support.premium');

        self::assertTrue($decision->allowed);
        self::assertSame(CommercialEntitlementEligibilityState::Effective, $decision->eligibility->state);
        self::assertSame('support.premium', $decision->eligibility->entitlementReference);
    }

    public function test_restricts_premium_support_when_the_subscription_is_suspended(): void
    {
        [$actor, $subscription] = $this->subscriptionWithEntitlement();
        (new CommercialSubscriptionStore($this))->transition($subscription, 2,
            CommercialSubscriptionState::Suspended, $actor, 'suspend premium support subscription');

        $decision = (new CommercialSupportEntitlementResolver)->resolve($subscription, 'support.premium');

        self::assertFalse($decision->allowed);
        self::assertSame(CommercialEntitlementEligibilityState::Restricted, $decision->eligibility->state);
    }

    public function test_does_not_grant_premium_support_for_an_unregistered_entitlement(): void
    {
        [, $subscription] = $this->subscriptionWithEntitlement();

        $decision = (new CommercialSupportEntitlementResolver)->resolve($subscription, 'support.missing');

        self::assertFalse($decision->allowed);
        self::assertSame(CommercialEntitlementEligibilityState::Missing, $decision->eligibility->state);
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function subscriptionWithEntitlement(): array
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new CommercialCatalogueDefinitionStore($this);
        $entitlement = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Entitlement, 'support.premium', 1,
            ['value_type' => 'boolean', 'unit' => 'enabled', 'context' => 'customer', 'composition' => 'boolean'],
        ), $actor, 'register premium support entitlement');
        $catalogue->transitionVersion($entitlement, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish premium support entitlement');
        $entitlementCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'support.premium')->value('id')));
        $catalogue->transitionCatalogue($entitlementCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate premium support entitlement');

        $product = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.support-plan', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => ['support.premium'],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register support product');
        $catalogue->transitionVersion($product, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish support product');
        $productCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.support-plan')->value('id')));
        $catalogue->transitionCatalogue($productCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate support product');

        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:support-1', 'main.portal',
        ), $actor, 'register support commercial account');
        $subscription = (new CommercialSubscriptionStore($this))->createPending(new CommercialSubscriptionDefinition(
            CommercialSubscriptionFamily::Customer, 'organization:support-1', 'commercial-account:support-1',
            'customer.support-plan', 1, ['terms_reference' => 'terms.support.v1'],
            new DateTimeImmutable('2020-01-01T00:00:00+00:00'), new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
        ), $actor, 'create support subscription');
        (new CommercialSubscriptionStore($this))->transition($subscription, 1, CommercialSubscriptionState::Active,
            $actor, 'activate support subscription');

        return [$actor, $subscription];
    }

    private function stringValue(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            self::fail('The expected support catalogue identity is unavailable.');
        }

        return $value;
    }
}
