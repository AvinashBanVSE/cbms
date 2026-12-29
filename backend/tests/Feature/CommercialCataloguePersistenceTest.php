<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialCataloguePersistenceTest extends TestCase implements AuthorityChangeGuard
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

    public function test_registers_a_non_serving_product_definition_and_keeps_it_in_draft(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'service-provider.base', 1,
            ['family' => 'service_provider', 'module_references' => ['module.core']],
        ), $actor, 'register development product contract');

        self::assertSame('draft', DB::table('commercial_catalogues')->where('stable_reference', 'service-provider.base')->value('state'));
        self::assertSame('draft', DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('state'));
        self::assertSame(1, DB::table('commercial_catalogue_history')->where('version_id', $version->value)->count());
        self::assertSame(['commercial_catalogues.register'], $this->operations);
    }

    public function test_creates_a_new_immutable_version_and_allows_only_draft_edits(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $first = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::PriceBook, 'default.price-book', 1,
            ['currency' => 'INR', 'terms' => 'configured'],
        ), $actor, 'register price book contract');
        $second = $store->registerNextDraftVersion(CommercialCatalogueRecordType::PriceBook, 'default.price-book',
            ['currency' => 'INR', 'terms' => 'configured-v2'], $actor, 'create price book version');

        self::assertSame(2, (int) DB::table('commercial_catalogue_versions')->where('id', $second->value)->value('version'));
        self::assertSame(2, $store->editDraftVersion($second, 1, ['currency' => 'INR', 'terms' => 'configured-v2-reviewed'],
            $actor, 'revise draft price book'));
        self::assertSame(1, (int) DB::table('commercial_catalogue_versions')->where('id', $first->value)->value('version'));
    }

    public function test_typed_entitlements_reject_executable_content_and_preserve_composition_metadata(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Entitlement, 'storage.capacity', 1,
            ['value_type' => 'integer', 'unit' => 'byte', 'context' => 'organization', 'composition' => 'maximum'],
        ), $actor, 'register typed entitlement contract');

        self::assertSame(['value_type' => 'integer', 'unit' => 'byte', 'context' => 'organization', 'composition' => 'maximum'],
            DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('definition')
                ? json_decode((string) DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('definition'), true)
                : null);

        try {
            new CommercialCatalogueDefinition(CommercialCatalogueRecordType::Entitlement, 'storage.bad', 1,
                ['value_type' => 'integer', 'unit' => 'byte', 'context' => 'organization', 'composition' => 'maximum',
                    'formula' => 'arbitrary()']);
            self::fail('Executable entitlement content was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('executable', strtolower($exception->getMessage()));
        }
    }

    public function test_publishing_requires_authority_and_active_catalogue_requires_published_version(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module, 'module.core', 1, [
                'module_id' => CanonicalIdentifier::generate()->value,
                'supported_entity_types' => ['organization'], 'resources' => ['module.settings'],
                'actions' => ['read'], 'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
            ],
        ), $actor, 'register module contract');
        $catalogue = CanonicalIdentifier::fromString((string) DB::table('commercial_catalogues')
            ->where('stable_reference', 'module.core')->value('id'));

        try {
            $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active, $actor, 'activate unpublished module');
            self::fail('An unpublished catalogue became active.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('An active commercial catalogue requires a published version.', $exception->getMessage());
        }
        self::assertSame(2, $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish reviewed module contract'));
        self::assertSame(2, $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active,
            $actor, 'activate published module contract'));
    }
}
