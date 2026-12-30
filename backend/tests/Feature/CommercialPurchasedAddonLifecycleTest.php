<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialAddonState;
use App\Application\Commercial\CommercialAddonType;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialPurchasedAddonDefinition;
use App\Application\Commercial\CommercialPurchasedAddonRenewalDefinition;
use App\Application\Commercial\CommercialPurchasedAddonStore;
use App\Application\Commercial\CommercialSubscriptionDefinition;
use App\Application\Commercial\CommercialSubscriptionFamily;
use App\Application\Commercial\CommercialSubscriptionState;
use App\Application\Commercial\CommercialSubscriptionStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialPurchasedAddonLifecycleTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_persists_pending_addon_and_enforces_its_lifecycle(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $addon = $addons->createPending($this->definition($subscription), $actor, 'create accepted add-on terms');

        self::assertSame(2, $addons->transition($addon, 1, CommercialAddonState::Active,
            $actor, 'activate eligible add-on'));
        self::assertSame(3, $addons->transition($addon, 2, CommercialAddonState::Suspended,
            $actor, 'restrict add-on'));
        self::assertSame(4, $addons->transition($addon, 3, CommercialAddonState::Active,
            $actor, 'restore add-on'));
        self::assertSame(5, $addons->transition($addon, 4, CommercialAddonState::Cancelled,
            $actor, 'cancel add-on at governed boundary'));

        $row = DB::table('commercial_purchased_addons')->where('id', $addon->value)->first();
        self::assertNotNull($row);
        self::assertSame('cancelled', $row->state);
        self::assertEquals(5, $row->revision);
        self::assertSame(5, DB::table('commercial_purchased_addon_history')->where('addon_id', $addon->value)->count());
        self::assertSame('cancelled', $addons->snapshot($addon)['state']);

        try {
            $addons->snapshot(CanonicalIdentifier::generate());
            self::fail('A missing purchased add-on snapshot was returned.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Purchased add-on is unavailable.', $exception->getMessage());
        }
    }

    public function test_rejects_terminal_revival_and_wrong_base_binding(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $definition = $this->definition($subscription);
        $addon = $addons->createPending($definition, $actor, 'create add-on for terminal test');
        $addons->transition($addon, 1, CommercialAddonState::Cancelled,
            $actor, 'cancel add-on');

        try {
            $addons->transition($addon, 2, CommercialAddonState::Active,
                $actor, 'reject terminal revival');
            self::fail('A cancelled add-on was revived.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('transition', strtolower($exception->getMessage()));
        }

        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:other', 'main-portal:direct',
        ), $actor, 'register mismatched binding account');
        try {
            $addons->createPending(new CommercialPurchasedAddonDefinition(
                CommercialAddonType::Feature, 'organization:other', 'commercial-account:other',
                'addon.feature.analytics', 1, $subscription, null,
                $definition->acceptedTerms, $definition->effectiveFrom, $definition->effectiveUntil,
            ), $actor, 'reject mismatched base subscription');
            self::fail('A mismatched base subscription binding was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('binding', strtolower($exception->getMessage()));
        }
    }

    public function test_schedules_a_non_overlapping_addon_renewal_with_lineage(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $current = $addons->createPending($this->definition($subscription), $actor,
            'create current add-on term');
        $addons->transition($current, 1, CommercialAddonState::Active, $actor,
            'activate current add-on term');

        $renewal = $addons->scheduleRenewal(new CommercialPurchasedAddonRenewalDefinition(
            $current,
            new CommercialPurchasedAddonDefinition(
                CommercialAddonType::Feature,
                'organization:addon-test',
                'commercial-account:addon-test',
                'addon.feature.analytics',
                1,
                $subscription,
                null,
                ['terms_reference' => 'approved.addon.terms.v2'],
                new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
                new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
            ),
        ), $actor, 'schedule accepted add-on renewal');

        self::assertSame('pending_activation', DB::table('commercial_purchased_addons')
            ->where('id', $renewal->value)->value('state'));
        self::assertSame($current->value, DB::table('commercial_purchased_addons')
            ->where('id', $renewal->value)->value('replaces_addon_id'));
    }

    public function test_rejects_an_addon_renewal_that_overlaps_the_current_term(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $current = $addons->createPending($this->definition($subscription), $actor,
            'create current add-on term');
        $addons->transition($current, 1, CommercialAddonState::Active, $actor,
            'activate current add-on term');

        $this->expectExceptionMessage('overlap');
        $addons->scheduleRenewal(new CommercialPurchasedAddonRenewalDefinition(
            $current,
            new CommercialPurchasedAddonDefinition(
                CommercialAddonType::Feature,
                'organization:addon-test',
                'commercial-account:addon-test',
                'addon.feature.analytics',
                1,
                $subscription,
                null,
                ['terms_reference' => 'approved.addon.terms.v2'],
                new DateTimeImmutable('2028-06-01T00:00:00+00:00'),
                new DateTimeImmutable('2029-06-06T00:00:00+00:00'),
            ),
        ), $actor, 'reject overlapping add-on renewal');
    }

    public function test_expiration_transition_requires_the_effective_term_to_end(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $addon = $addons->createPending($this->definition($subscription), $actor, 'create expiring add-on');

        try {
            $addons->transition($addon, 1, CommercialAddonState::Expired, $actor,
                'reject early add-on expiration');
            self::fail('An active-term add-on was expired early.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Purchased add-on validity has not expired.', $exception->getMessage());
        }

        $expiredDefinition = new CommercialPurchasedAddonDefinition(
            CommercialAddonType::Feature, 'organization:addon-test', 'commercial-account:addon-test',
            'addon.feature.analytics', 1, $subscription, null,
            ['terms_reference' => 'approved.addon.terms.v1'],
            now()->subDays(2)->toDateTimeImmutable(), now()->subMinute()->toDateTimeImmutable(),
        );
        $expiredAddon = $addons->createPending($expiredDefinition, $actor, 'create ended add-on');
        self::assertSame(2, $addons->transition($expiredAddon, 1, CommercialAddonState::Expired, $actor,
            'expire ended add-on term'));
    }

    public function test_rejects_unavailable_catalogue_and_binding_states_without_accepting_an_addon(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $definition = $this->definition($subscription);
        $catalogue = DB::table('commercial_catalogues')->where('stable_reference', $definition->addonReference);
        $product = DB::table('commercial_catalogues')->where('stable_reference', 'customer.base.addon-test');

        try {
            $addons->transition(CanonicalIdentifier::generate(), 99, CommercialAddonState::Active,
                $actor, 'reject missing addon transition');
            self::fail('A missing purchased add-on transition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Purchased add-on is unavailable for transition.', $exception->getMessage());
        }

        $catalogue->update(['state' => CommercialCatalogueRecordState::Inactive->value]);
        try {
            $addons->createPending($definition, $actor, 'reject inactive addon catalogue');
            self::fail('An inactive add-on catalogue was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Purchased add-on catalogue definition is not eligible.', $exception->getMessage());
        }
        $catalogue->update(['state' => CommercialCatalogueRecordState::Active->value]);

        $productId = $product->value('id');
        DB::table('commercial_catalogue_versions')->where('catalogue_id', $productId)->update([
            'definition' => json_encode([
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => [],
            ], JSON_THROW_ON_ERROR),
        ]);
        try {
            $addons->createPending($definition, $actor, 'reject incompatible addon product');
            self::fail('An add-on incompatible with the base product was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Purchased add-on is incompatible with the base product.', $exception->getMessage());
        }

        DB::table('commercial_catalogue_versions')->where('catalogue_id', $productId)->update([
            'definition' => json_encode([
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => ['feature'],
                'restriction_references' => [], 'override_references' => [],
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'state' => CommercialSubscriptionState::Cancelled->value,
        ]);
        try {
            $addons->createPending($definition, $actor, 'reject cancelled base subscription');
            self::fail('A cancelled base subscription accepted an add-on.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Purchased add-on base subscription is not eligible.', $exception->getMessage());
        }
        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'state' => CommercialSubscriptionState::Active->value,
        ]);

    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier,CommercialPurchasedAddonStore} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new CommercialCatalogueDefinitionStore($this);
        $productVersion = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.base.addon-test', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => ['feature'],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register add-on base product');
        $catalogue->transitionVersion($productVersion, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish add-on base product');
        $productIdValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.base.addon-test')->value('id');
        self::assertIsString($productIdValue);
        $productId = CanonicalIdentifier::fromString($productIdValue);
        $catalogue->transitionCatalogue($productId, CommercialCatalogueRecordState::Active, $actor,
            'activate add-on base product');

        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:addon-test', 'main-portal:direct',
        ), $actor, 'register add-on commercial account');

        $addonVersion = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::AddonType, 'addon.feature.analytics', 1,
            ['addon_type' => 'feature'],
        ), $actor, 'register feature add-on');
        $catalogue->transitionVersion($addonVersion, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish feature add-on');
        $addonIdValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'addon.feature.analytics')->value('id');
        self::assertIsString($addonIdValue);
        $addonId = CanonicalIdentifier::fromString($addonIdValue);
        $catalogue->transitionCatalogue($addonId, CommercialCatalogueRecordState::Active, $actor,
            'activate feature add-on');

        $subscriptions = new CommercialSubscriptionStore($this);
        $subscription = $subscriptions->createPending(new CommercialSubscriptionDefinition(
            CommercialSubscriptionFamily::Customer, 'organization:addon-test', 'commercial-account:addon-test',
            'customer.base.addon-test', 1,
            ['price_reference' => 'approved.price.addon', 'policy_reference' => 'approved.policy.addon'],
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'), new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        ), $actor, 'create add-on base subscription');
        $subscriptions->transition($subscription, 1, CommercialSubscriptionState::Active, $actor,
            'activate add-on base subscription');

        return [$actor, $subscription, new CommercialPurchasedAddonStore($this)];
    }

    private function definition(CanonicalIdentifier $subscription): CommercialPurchasedAddonDefinition
    {
        return new CommercialPurchasedAddonDefinition(
            CommercialAddonType::Feature, 'organization:addon-test', 'commercial-account:addon-test',
            'addon.feature.analytics', 1, $subscription, null,
            ['terms_reference' => 'approved.addon.terms.v1'],
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'), new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );
    }
}
