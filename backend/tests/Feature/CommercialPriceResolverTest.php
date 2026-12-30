<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialPriceResolver;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialPriceResolverTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_resolves_one_active_published_price_for_the_requested_context_and_time(): void
    {
        $this->publishProductAndPriceBook();

        $selection = (new CommercialPriceResolver)->resolve(
            'customer.priceable', 1, 'main.portal', 'customer.standard',
            new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );

        self::assertSame('price.monthly.v1', $selection->priceReference);
        self::assertSame('INR', $selection->currency);
        self::assertSame(1500, $selection->amountMinor);
        self::assertSame('monthly', $selection->billingIntervalReference);
        self::assertSame('default.price-book', $selection->priceBookReference);
        self::assertSame(1, $selection->priceBookVersion);
    }

    public function test_rejects_a_missing_or_expired_eligible_price(): void
    {
        $this->publishProductAndPriceBook();
        $resolver = new CommercialPriceResolver;

        foreach ([
            ['customer.unknown', 'missing eligible price'],
            ['customer.standard', 'expired eligible price'],
        ] as [$eligibility, $label]) {
            try {
                $resolver->resolve(
                    'customer.priceable', 1, 'main.portal', $eligibility,
                    new DateTimeImmutable($label === 'expired eligible price'
                        ? '2031-01-01T00:00:00+00:00' : '2029-01-01T00:00:00+00:00'),
                );
                self::fail('An unavailable commercial price was selected.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Commercial price is missing or conflicting.', $exception->getMessage());
            }
        }
    }

    public function test_rejects_overlapping_active_prices_for_the_same_eligibility(): void
    {
        $this->publishProductAndPriceBook([
            [
                'price_reference' => 'price.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1500,
                'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'customer.standard',
                'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2030-01-01T00:00:00+00:00',
            ],
            [
                'price_reference' => 'price.monthly.v2', 'currency' => 'INR', 'amount_minor' => 1600,
                'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'customer.standard',
                'valid_from' => '2029-01-01T00:00:00+00:00', 'valid_until' => '2031-01-01T00:00:00+00:00',
            ],
        ]);

        $this->expectExceptionMessage('Commercial price is missing or conflicting.');
        (new CommercialPriceResolver)->resolve(
            'customer.priceable', 1, 'main.portal', 'customer.standard',
            new DateTimeImmutable('2029-06-01T00:00:00+00:00'),
        );
    }

    /** @param list<array<string,mixed>>|null $prices */
    private function publishProductAndPriceBook(?array $prices = null): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $product = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.priceable', 1,
            [
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => [],
            ],
        ), $actor, 'register priceable product');
        $store->transitionVersion($product, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish priceable product');
        $productCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.priceable')->value('id')));
        $store->transitionCatalogue($productCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate priceable product');

        $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::PriceBook, 'default.price-book', 1,
            [
                'product_reference' => 'customer.priceable', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal',
                'prices' => $prices ?? [[
                    'price_reference' => 'price.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1500,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'customer.standard',
                    'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2030-01-01T00:00:00+00:00',
                ]],
            ],
        ), $actor, 'register price book');
        $priceBook = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.stable_reference', 'default.price-book')->value('versions.id')));
        $store->transitionVersion($priceBook, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish price book');
        $priceBookCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'default.price-book')->value('id')));
        $store->transitionCatalogue($priceBookCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate price book');
    }

    private function stringValue(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            self::fail('The expected commercial catalogue identity is unavailable.');
        }

        return $value;
    }
}
