<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialOfferResolver;
use App\Application\Commercial\CommercialPolicyModel;
use App\Application\Commercial\CommercialProviderAgreementDefinition;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommercialOfferResolverTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_resolves_the_product_price_agreement_and_policy_together(): void
    {
        $this->publishOfferDefinitions();

        $offer = (new CommercialOfferResolver)->resolve(
            'provider.main', 'customer.priceable', 1, 'main.portal', 'customer.standard',
            'terms.provider.v1', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );

        self::assertSame('price.monthly.v1', $offer->price->priceReference);
        self::assertSame('agreement.default', $offer->agreement->agreementReference);
        self::assertSame('policy.direct.v1', $offer->policyReference);
        self::assertSame(1, $offer->policyVersion);
        self::assertSame(CommercialPolicyModel::DirectSales, $offer->policy->model);
        self::assertSame('terms.provider.v1', $offer->termReference);
    }

    public function test_exposes_an_immutable_offer_snapshot_without_executable_rules(): void
    {
        $this->publishOfferDefinitions();

        $snapshot = (new CommercialOfferResolver)->resolve(
            'provider.main', 'customer.priceable', 1, 'main.portal', 'customer.standard',
            'terms.provider.v1', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        )->snapshot();

        self::assertSame('customer.priceable', $snapshot['product_reference']);
        self::assertSame(1, $snapshot['product_version']);
        self::assertSame('price.monthly.v1', $snapshot['price_reference']);
        self::assertSame(1500, $snapshot['amount_minor']);
        self::assertSame('agreement.default', $snapshot['provider_agreement_reference']);
        self::assertSame(1, $snapshot['provider_agreement_version']);
        self::assertSame('policy.direct.v1', $snapshot['policy_reference']);
        self::assertSame(1, $snapshot['policy_version']);
        self::assertSame('terms.provider.v1', $snapshot['term_reference']);
        self::assertArrayNotHasKey('rate', $snapshot['policy']);
        self::assertArrayNotHasKey('credentials', $snapshot['provider_agreement']);
    }

    public function test_rejects_an_offer_without_an_exact_matching_policy(): void
    {
        $this->publishOfferDefinitions();

        $this->expectExceptionMessage('Commercial policy is missing or conflicting.');
        (new CommercialOfferResolver)->resolve(
            'provider.main', 'customer.priceable', 1, 'main.portal', 'customer.standard',
            'terms.unknown', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );
    }

    public function test_rejects_two_active_policies_for_the_same_offer(): void
    {
        $this->publishOfferDefinitions();
        $this->publishPolicy('policy.direct.v2');

        $this->expectExceptionMessage('Commercial policy is missing or conflicting.');
        (new CommercialOfferResolver)->resolve(
            'provider.main', 'customer.priceable', 1, 'main.portal', 'customer.standard',
            'terms.provider.v1', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );
    }

    private function publishOfferDefinitions(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $product = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.priceable', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register offer product');
        $store->transitionVersion($product, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish offer product');
        $productCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.priceable')->value('id')));
        $store->transitionCatalogue($productCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate offer product');

        $priceBook = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::PriceBook, 'price.offer.v1', 1,
            ['product_reference' => 'customer.priceable', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'price.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1500,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'customer.standard',
                    'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2030-01-01T00:00:00+00:00',
                ]]],
        ), $actor, 'register offer price');
        $store->transitionVersion($priceBook, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish offer price');
        $priceCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'price.offer.v1')->value('id')));
        $store->transitionCatalogue($priceCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate offer price');

        $agreement = new CommercialProviderAgreementDefinition(
            'provider.main', CommercialPolicyModel::DirectSales, ['customer.priceable'], ['terms.provider.v1'],
            'portal.seller', 'portal.issuer', 'portal.collector', 'provider.beneficiary', 'INR',
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'), new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
        );
        $agreementVersion = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::ProviderAgreement, 'agreement.default', 1, $agreement->toArray(),
        ), $actor, 'register offer agreement');
        $store->transitionVersion($agreementVersion, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish offer agreement');
        $agreementCatalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', 'agreement.default')->value('id')));
        $store->transitionCatalogue($agreementCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate offer agreement');

        $this->publishPolicy('policy.direct.v1', $actor, $store);
    }

    private function publishPolicy(string $reference, ?CanonicalIdentifier $actor = null,
        ?CommercialCatalogueDefinitionStore $store = null): void
    {
        $actor ??= CanonicalIdentifier::generate();
        $store ??= new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::CommercialPolicy, $reference, 1,
            ['model' => CommercialPolicyModel::DirectSales->value,
                'product_references' => ['customer.priceable'],
                'provider_agreement_references' => ['agreement.default'],
                'eligibility_references' => ['customer.standard'],
                'term_references' => ['terms.provider.v1']],
        ), $actor, 'register offer policy');
        $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish offer policy');
        $catalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', $reference)->value('id')));
        $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate offer policy');
    }

    private function stringValue(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            self::fail('The expected commercial offer identity is unavailable.');
        }

        return $value;
    }
}
