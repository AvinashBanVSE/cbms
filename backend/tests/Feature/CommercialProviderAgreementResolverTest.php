<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialPolicyModel;
use App\Application\Commercial\CommercialProviderAgreementDefinition;
use App\Application\Commercial\CommercialProviderAgreementResolver;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialProviderAgreementResolverTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_resolves_one_active_published_agreement_for_provider_product_and_time(): void
    {
        $this->publishAgreement('agreement.default', ['customer.priceable']);

        $selection = (new CommercialProviderAgreementResolver)->resolve(
            'provider.main', 'customer.priceable', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );

        self::assertSame('agreement.default', $selection->agreementReference);
        self::assertSame(1, $selection->agreementVersion);
        self::assertSame(CommercialPolicyModel::DirectSales, $selection->definition->model);
        self::assertSame('provider.main', $selection->definition->providerReference);
        self::assertSame('portal.seller', $selection->definition->sellerReference);
        self::assertSame('customer.priceable', $selection->definition->productReferences[0] ?? null);
    }

    public function test_rejects_a_product_without_an_eligible_agreement(): void
    {
        $this->publishAgreement('agreement.product', ['customer.priceable']);

        $this->expectExceptionMessage('Commercial provider agreement is missing or conflicting.');
        (new CommercialProviderAgreementResolver)->resolve(
            'provider.main', 'customer.other', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );
    }

    public function test_rejects_conflicting_active_agreements_in_the_same_context(): void
    {
        $this->publishAgreement('agreement.one', ['customer.priceable']);
        $this->publishAgreement('agreement.two', ['customer.priceable']);

        $this->expectExceptionMessage('Commercial provider agreement is missing or conflicting.');
        (new CommercialProviderAgreementResolver)->resolve(
            'provider.main', 'customer.priceable', new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );
    }

    public function test_provider_identity_cannot_change_across_agreement_versions(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $definition = $this->definition('provider.main');
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::ProviderAgreement, 'agreement.immutable', 1, $definition->toArray(),
        ), $actor, 'register immutable provider agreement');

        try {
            $store->registerNextDraftVersion(CommercialCatalogueRecordType::ProviderAgreement, 'agreement.immutable',
                $this->definition('provider.other')->toArray(), $actor, 'reject changed agreement provider');
            self::fail('A provider agreement changed its provider identity across versions.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial provider agreement identity cannot change.', $exception->getMessage());
        }

        self::assertSame(1, DB::table('commercial_catalogue_versions')->where('id', $version->value)->count());
    }

    /** @param list<string> $products */
    private function publishAgreement(string $reference, array $products): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::ProviderAgreement, $reference, 1,
            $this->definition('provider.main', $products)->toArray(),
        ), $actor, 'register provider agreement');
        $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish provider agreement');
        $catalogue = CanonicalIdentifier::fromString($this->stringValue(DB::table('commercial_catalogues')
            ->where('stable_reference', $reference)->value('id')));
        $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate provider agreement');
    }

    /** @param list<string> $products */
    private function definition(string $provider, array $products = []): CommercialProviderAgreementDefinition
    {
        return new CommercialProviderAgreementDefinition(
            $provider, CommercialPolicyModel::DirectSales, $products, ['terms.provider.v1'],
            'portal.seller', 'portal.issuer', 'portal.collector', 'provider.beneficiary', 'INR',
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'),
            new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
        );
    }

    private function stringValue(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            self::fail('The expected provider agreement identity is unavailable.');
        }

        return $value;
    }
}
