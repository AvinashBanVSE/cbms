<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAddonType;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialPurchasedAddonDefinition;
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

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_persists_pending_addon_and_enforces_its_lifecycle(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $addon = $addons->createPending($this->definition($subscription), $actor, 'create accepted add-on terms');

        self::assertSame(2, $addons->transition($addon, 1, \App\Application\Commercial\CommercialAddonState::Active,
            $actor, 'activate eligible add-on'));
        self::assertSame(3, $addons->transition($addon, 2, \App\Application\Commercial\CommercialAddonState::Suspended,
            $actor, 'restrict add-on'));
        self::assertSame(4, $addons->transition($addon, 3, \App\Application\Commercial\CommercialAddonState::Active,
            $actor, 'restore add-on'));
        self::assertSame(5, $addons->transition($addon, 4, \App\Application\Commercial\CommercialAddonState::Cancelled,
            $actor, 'cancel add-on at governed boundary'));

        $row = DB::table('commercial_purchased_addons')->where('id', $addon->value)->first();
        self::assertNotNull($row);
        self::assertSame('cancelled', $row->state);
        self::assertSame(5, (int) $row->revision);
        self::assertSame(5, DB::table('commercial_purchased_addon_history')->where('addon_id', $addon->value)->count());
    }

    public function test_rejects_terminal_revival_and_wrong_base_binding(): void
    {
        [$actor, $subscription, $addons] = $this->fixtures();
        $definition = $this->definition($subscription);
        $addon = $addons->createPending($definition, $actor, 'create add-on for terminal test');
        $addons->transition($addon, 1, \App\Application\Commercial\CommercialAddonState::Cancelled,
            $actor, 'cancel add-on');

        try {
            $addons->transition($addon, 2, \App\Application\Commercial\CommercialAddonState::Active,
                $actor, 'reject terminal revival');
            self::fail('A cancelled add-on was revived.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('transition', strtolower($exception->getMessage()));
        }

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
        $productId = CanonicalIdentifier::fromString((string) DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.base.addon-test')->value('id'));
        $catalogue->transitionCatalogue($productId, CommercialCatalogueRecordState::Active, $actor,
            'activate add-on base product');

        $addonVersion = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::AddonType, 'addon.feature.analytics', 1,
            ['addon_type' => 'feature'],
        ), $actor, 'register feature add-on');
        $catalogue->transitionVersion($addonVersion, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish feature add-on');
        $addonId = CanonicalIdentifier::fromString((string) DB::table('commercial_catalogues')
            ->where('stable_reference', 'addon.feature.analytics')->value('id'));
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
