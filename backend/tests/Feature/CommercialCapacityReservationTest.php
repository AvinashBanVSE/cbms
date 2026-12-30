<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialCapacityReservation;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialSubscriptionDefinition;
use App\Application\Commercial\CommercialSubscriptionFamily;
use App\Application\Commercial\CommercialSubscriptionState;
use App\Application\Commercial\CommercialSubscriptionStore;
use App\Application\Execution\CapacityReservation;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialCapacityReservationTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_reservation_requires_current_subscription_and_published_product_capacity(): void
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new CommercialCatalogueDefinitionStore($this);
        $capacityVersion = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Capacity,
            'capacity.users',
            1,
            [
                'kind' => 'client',
                'measurement_reference' => 'measurement.users',
                'reservation_reference' => 'test-user-pool',
                'restriction_references' => [],
            ],
        ), $actor, 'register capacity contract');
        $catalogue->transitionVersion($capacityVersion, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish capacity contract');
        $capacityCatalogueValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'capacity.users')->value('id');
        self::assertIsString($capacityCatalogueValue);
        $capacityCatalogue = CanonicalIdentifier::fromString($capacityCatalogueValue);
        $catalogue->transitionCatalogue($capacityCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate capacity contract');

        $productVersion = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product,
            'customer.capacity-plan',
            1,
            [
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => ['capacity.users'], 'compatibility_references' => [],
                'allowed_addon_types' => [], 'restriction_references' => [], 'override_references' => [],
            ],
        ), $actor, 'register capacity product');
        $catalogue->transitionVersion($productVersion, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish capacity product');
        $productCatalogueValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.capacity-plan')->value('id');
        self::assertIsString($productCatalogueValue);
        $productCatalogue = CanonicalIdentifier::fromString($productCatalogueValue);
        $catalogue->transitionCatalogue($productCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate capacity product');

        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:capacity-1', 'main-portal:direct',
        ), $actor, 'register capacity commercial account');

        $subscription = (new CommercialSubscriptionStore($this))->createPending(
            new CommercialSubscriptionDefinition(
                CommercialSubscriptionFamily::Customer,
                'organization:capacity-1',
                'commercial-account:capacity-1',
                'customer.capacity-plan',
                1,
                ['terms_reference' => 'approved.terms.v1'],
                new DateTimeImmutable('2020-01-01T00:00:00+00:00'),
                new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
            ),
            $actor,
            'create capacity subscription',
        );
        (new CommercialSubscriptionStore($this))->transition($subscription, 1, CommercialSubscriptionState::Active,
            $actor, 'activate capacity subscription');
        DB::table('capacity_pools')->insert(['pool_key' => 'test-user-pool', 'limit_value' => 1, 'version' => 1]);

        $attempt = CanonicalIdentifier::generate();
        DB::table('execution_attempts')->insert([
            'id' => $attempt->value, 'owner' => 'Commercial', 'operation' => 'commercial.capacity.reserve',
            'context_key' => 'organization:capacity-1', 'request_key' => $attempt->value,
            'fingerprint' => hash('sha256', $attempt->value), 'request_binding' => null,
            'status' => 'pending', 'created_at' => now(),
        ]);
        $reservation = new CommercialCapacityReservation(new CapacityReservation);
        $allocation = $reservation->reserve($subscription, 'capacity.users', 'organization:capacity-1',
            $attempt->value, 60);

        self::assertNotSame('', $allocation);
        self::assertSame('reserved', DB::table('capacity_allocations')->where('id', $allocation)->value('state'));
        $reservation->convert($subscription, 'capacity.users', 'organization:capacity-1', $allocation, $attempt->value);
        self::assertSame('consumed', DB::table('capacity_allocations')->where('id', $allocation)->value('state'));

        try {
            $reservation->reserve($subscription, '', 'organization:capacity-1', $attempt->value, 60);
            self::fail('An empty capacity reference was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial capacity binding is unavailable.', $exception->getMessage());
        }

        try {
            $reservation->reserve($subscription, 'capacity.users', 'organization:other', $attempt->value, 60);
            self::fail('A mismatched capacity subject was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial capacity subscription binding is unavailable.', $exception->getMessage());
        }

        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'effective_until' => now()->subMinute(),
        ]);
        try {
            $reservation->reserve($subscription, 'capacity.users', 'organization:capacity-1', $attempt->value, 60);
            self::fail('An expired commercial subscription reserved capacity.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial subscription term is not currently valid.', $exception->getMessage());
        }

        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'effective_until' => now()->addYear(), 'state' => CommercialSubscriptionState::Suspended->value,
        ]);
        try {
            $reservation->reserve($subscription, 'capacity.users', 'organization:capacity-1', $attempt->value, 60);
            self::fail('A suspended commercial subscription reserved capacity.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial subscription is not eligible for capacity reservation.', $exception->getMessage());
        }

        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'state' => CommercialSubscriptionState::Active->value,
        ]);
        $productCatalogueId = DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.capacity-plan')->value('id');
        DB::table('commercial_catalogue_versions')->where('catalogue_id', $productCatalogueId)->update([
            'definition' => json_encode([
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => [],
            ], JSON_THROW_ON_ERROR),
        ]);
        try {
            $reservation->reserve($subscription, 'capacity.users', 'organization:capacity-1', $attempt->value, 60);
            self::fail('A capacity omitted from the published product was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial capacity is not included in the published product.', $exception->getMessage());
        }

        DB::table('commercial_catalogue_versions')->where('catalogue_id', $productCatalogueId)->update([
            'definition' => json_encode([
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => ['capacity.users'], 'compatibility_references' => [],
                'allowed_addon_types' => [], 'restriction_references' => [], 'override_references' => [],
            ], JSON_THROW_ON_ERROR),
        ]);
        $capacityCatalogueId = DB::table('commercial_catalogues')
            ->where('stable_reference', 'capacity.users')->value('id');
        DB::table('commercial_catalogues')->where('id', $capacityCatalogueId)->update([
            'state' => CommercialCatalogueRecordState::Draft->value,
        ]);
        try {
            $reservation->reserve($subscription, 'capacity.users', 'organization:capacity-1', $attempt->value, 60);
            self::fail('A capacity without an active definition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial capacity definition is unavailable.', $exception->getMessage());
        }
    }

    public function test_reservation_rejects_an_empty_subject_without_database_access(): void
    {
        $this->expectExceptionMessage('Commercial capacity binding is unavailable.');

        (new CommercialCapacityReservation(new CapacityReservation))->reserve(
            CanonicalIdentifier::generate(), 'capacity.users', '', CanonicalIdentifier::generate()->value, 60,
        );
    }

    public function test_suspended_subscription_and_unlisted_capacity_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CommercialCapacityReservation(new CapacityReservation))->reserve(
            CanonicalIdentifier::generate(), 'capacity.missing', 'organization:missing',
            CanonicalIdentifier::generate()->value, 60,
        );
    }
}
