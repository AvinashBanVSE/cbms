<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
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
            ['family' => 'service_provider', 'module_references' => ['module.core'], 'entitlement_references' => [],
                'capacity_references' => ['storage.capacity'], 'compatibility_references' => ['base.default'],
                'allowed_addon_types' => ['capacity', 'feature'], 'restriction_references' => ['provider.boundary'],
                'override_references' => ['portal.override']],
        ), $actor, 'register development product contract');

        self::assertSame('draft', DB::table('commercial_catalogues')->where('stable_reference', 'service-provider.base')->value('state'));
        self::assertSame('draft', DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('state'));
        self::assertSame(1, DB::table('commercial_catalogue_history')->where('version_id', $version->value)->count());
        self::assertSame(['commercial_catalogues.register'], $this->operations);
    }

    public function test_copies_a_catalogue_as_an_independent_draft_without_copying_history(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $sourceVersion = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'source.product', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register source product for copy');
        $store->transitionVersion($sourceVersion, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish source product for copy');
        $sourceCatalogueValue = DB::table('commercial_catalogues')->where('stable_reference', 'source.product')->value('id');
        self::assertIsString($sourceCatalogueValue);
        $sourceCatalogue = CanonicalIdentifier::fromString($sourceCatalogueValue);
        $store->transitionCatalogue($sourceCatalogue, CommercialCatalogueRecordState::Active, $actor,
            'activate source product for copy');

        $copiedVersion = $store->copyDraft($sourceCatalogue, 'copied.product', $actor,
            'copy source product as independent draft');
        $copiedCatalogue = DB::table('commercial_catalogues')->where('stable_reference', 'copied.product')->first();
        self::assertNotNull($copiedCatalogue);
        self::assertSame('draft', $copiedCatalogue->state);
        self::assertSame('draft', DB::table('commercial_catalogue_versions')->where('id', $copiedVersion->value)
            ->value('state'));
        self::assertSame(1, DB::table('commercial_catalogue_history')->where('version_id', $copiedVersion->value)->count());
        self::assertSame(1, DB::table('commercial_catalogue_versions')->where('catalogue_id', $copiedCatalogue->id)->count());
        self::assertSame(DB::table('commercial_catalogue_versions')->where('id', $sourceVersion->value)
            ->value('definition'), DB::table('commercial_catalogue_versions')->where('id', $copiedVersion->value)
            ->value('definition'));
        self::assertContains('commercial_catalogues.copy', $this->operations);
    }

    public function test_does_not_copy_a_base_plan_family_into_a_third_family_identity(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::BasePlanFamily, 'source.family', 1,
            ['family' => 'customer'],
        ), $actor, 'register source base-plan family');
        $catalogueValue = DB::table('commercial_catalogues')->where('stable_reference', 'source.family')->value('id');
        self::assertIsString($catalogueValue);

        try {
            $store->copyDraft(CanonicalIdentifier::fromString($catalogueValue), 'copied.family', $actor,
                'reject base-plan family copy');
            self::fail('A base-plan family was copied into a third family identity.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial base-plan families cannot be copied.', $exception->getMessage());
        }
        self::assertSame(1, DB::table('commercial_catalogue_versions')->where('id', $version->value)->count());
    }

    public function test_registers_exactly_one_draft_catalogue_identity_per_base_plan_family(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::BasePlanFamily, 'service-provider.family', 1,
            ['family' => 'service_provider'],
        ), $actor, 'register service provider family');
        $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::BasePlanFamily, 'customer.family', 1,
            ['family' => 'customer'],
        ), $actor, 'register customer family');

        try {
            $store->registerDraft(new CommercialCatalogueDefinition(
                CommercialCatalogueRecordType::BasePlanFamily, 'duplicate.family', 1,
                ['family' => 'customer'],
            ), $actor, 'reject duplicate customer family');
            self::fail('A duplicate base-plan family was registered.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('already registered', strtolower($exception->getMessage()));
        }
        self::assertSame(2, DB::table('commercial_catalogues')->where('record_type', 'base_plan_family')->count());
    }

    public function test_base_plan_family_identity_cannot_change_across_draft_versions_or_edits(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::BasePlanFamily, 'provider.family', 1,
            ['family' => 'service_provider'],
        ), $actor, 'register immutable provider family');

        foreach ([
            fn (): mixed => $store->registerNextDraftVersion(
                CommercialCatalogueRecordType::BasePlanFamily, 'provider.family', ['family' => 'customer'],
                $actor, 'reject changed provider family version',
            ),
            fn (): mixed => $store->editDraftVersion(
                $version, 1, ['family' => 'customer'], $actor, 'reject changed provider family draft',
            ),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('A base-plan family identity changed across a draft operation.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Commercial base-plan family identity cannot change.', $exception->getMessage());
            }
        }

        self::assertSame('service_provider', DB::table('commercial_catalogue_versions')
            ->where('id', $version->value)->value('definition->family'));
        self::assertSame(1, DB::table('commercial_catalogue_versions')
            ->where('catalogue_id', DB::table('commercial_catalogues')
                ->where('stable_reference', 'provider.family')->value('id'))->count());
    }

    public function test_module_identity_cannot_change_across_draft_versions_or_edits(): void
    {
        $actor = CanonicalIdentifier::generate();
        $moduleId = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module, 'module.identity', 1,
            ['module_id' => $moduleId->value, 'supported_entity_types' => ['organization'],
                'resources' => ['module.settings'], 'actions' => ['read'],
                'bindings' => [['resource' => 'module.settings', 'action' => 'read']]],
        ), $actor, 'register immutable module identity');
        $replacementModuleId = CanonicalIdentifier::generate();

        foreach ([
            fn (): mixed => $store->registerNextDraftVersion(
                CommercialCatalogueRecordType::Module, 'module.identity', ['module_id' => $replacementModuleId->value,
                    'supported_entity_types' => ['organization'], 'resources' => ['module.settings'],
                    'actions' => ['read'], 'bindings' => [['resource' => 'module.settings', 'action' => 'read']]],
                $actor, 'reject changed module version identity',
            ),
            fn (): mixed => $store->editDraftVersion($version, 1, ['module_id' => $replacementModuleId->value,
                'supported_entity_types' => ['organization'], 'resources' => ['module.settings'],
                'actions' => ['read'], 'bindings' => [['resource' => 'module.settings', 'action' => 'read']]],
                $actor, 'reject changed module draft identity'),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('A commercial module identity changed across a draft operation.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Commercial module identity cannot change.', $exception->getMessage());
            }
        }

        $storedDefinition = DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('definition');
        self::assertIsString($storedDefinition);
        $decodedDefinition = json_decode($storedDefinition, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decodedDefinition);
        self::assertSame($moduleId->value, $decodedDefinition['module_id'] ?? null);
        self::assertSame(1, DB::table('commercial_catalogue_versions')->where('catalogue_id',
            DB::table('commercial_catalogues')->where('stable_reference', 'module.identity')->value('id'))->count());
    }

    public function test_product_family_cannot_change_across_draft_versions_or_edits(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'stable.product', 1,
            ['family' => 'service_provider', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register immutable product family');
        $changedDefinition = ['family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
            'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
            'restriction_references' => [], 'override_references' => []];

        foreach ([
            fn (): mixed => $store->registerNextDraftVersion(
                CommercialCatalogueRecordType::Product, 'stable.product', $changedDefinition,
                $actor, 'reject changed product family version',
            ),
            fn (): mixed => $store->editDraftVersion($version, 1, $changedDefinition,
                $actor, 'reject changed product family draft'),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('A commercial product family changed across a draft operation.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Commercial product family identity cannot change.', $exception->getMessage());
            }
        }

        self::assertSame('service_provider', DB::table('commercial_catalogue_versions')
            ->where('id', $version->value)->value('definition->family'));
        self::assertSame(1, DB::table('commercial_catalogue_versions')->where('catalogue_id',
            DB::table('commercial_catalogues')->where('stable_reference', 'stable.product')->value('id'))->count());
    }

    public function test_capacity_kind_cannot_change_across_draft_versions_or_edits(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Capacity, 'stable.capacity', 1,
            ['kind' => 'storage.unified', 'measurement_reference' => 'storage.logical.aggregate',
                'reservation_reference' => 'storage.capacity.reservation', 'restriction_references' => []],
        ), $actor, 'register immutable capacity kind');
        $changedDefinition = ['kind' => 'client', 'measurement_reference' => 'storage.logical.aggregate',
            'reservation_reference' => 'storage.capacity.reservation', 'restriction_references' => []];

        foreach ([
            fn (): mixed => $store->registerNextDraftVersion(
                CommercialCatalogueRecordType::Capacity, 'stable.capacity', $changedDefinition,
                $actor, 'reject changed capacity kind version',
            ),
            fn (): mixed => $store->editDraftVersion($version, 1, $changedDefinition,
                $actor, 'reject changed capacity kind draft'),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('A commercial capacity kind changed across a draft operation.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Commercial capacity kind identity cannot change.', $exception->getMessage());
            }
        }

        self::assertSame('storage.unified', DB::table('commercial_catalogue_versions')
            ->where('id', $version->value)->value('definition->kind'));
        self::assertSame(1, DB::table('commercial_catalogue_versions')->where('catalogue_id',
            DB::table('commercial_catalogues')->where('stable_reference', 'stable.capacity')->value('id'))->count());
    }

    public function test_price_book_addon_and_entitlement_identity_cannot_change_across_draft_operations(): void
    {
        $this->assertStableIdentityRejected(
            CommercialCatalogueRecordType::PriceBook,
            'stable.price-book',
            ['product_reference' => 'service-provider.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'monthly.v1', 'currency' => 'INR', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2027-01-01T00:00:00+00:00', 'valid_until' => '2028-01-01T00:00:00+00:00',
                ]]],
            ['product_reference' => 'customer.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'monthly.v1', 'currency' => 'INR', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2027-01-01T00:00:00+00:00', 'valid_until' => '2028-01-01T00:00:00+00:00',
                ]]],
            'Commercial price book identity cannot change.',
        );
        $this->assertStableIdentityRejected(CommercialCatalogueRecordType::AddonType, 'stable.addon',
            ['addon_type' => 'feature'], ['addon_type' => 'capacity'],
            'Commercial add-on identity cannot change.');
        $this->assertStableIdentityRejected(CommercialCatalogueRecordType::Entitlement, 'stable.entitlement',
            ['value_type' => 'boolean', 'unit' => 'enabled', 'context' => 'customer', 'composition' => 'boolean'],
            ['value_type' => 'integer', 'unit' => 'enabled', 'context' => 'customer', 'composition' => 'maximum'],
            'Commercial entitlement identity cannot change.');
    }

    /** @param array<string,mixed> $original
     * @param  array<string,mixed>  $changed
     */
    private function assertStableIdentityRejected(
        CommercialCatalogueRecordType $type,
        string $reference,
        array $original,
        array $changed,
        string $message,
    ): void {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition($type, $reference, 1, $original),
            $actor, 'register stable commercial identity');
        foreach ([
            fn (): mixed => $store->registerNextDraftVersion($type, $reference, $changed, $actor,
                'reject changed stable identity version'),
            fn (): mixed => $store->editDraftVersion($version, 1, $changed, $actor,
                'reject changed stable identity draft'),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('A commercial identity changed across a draft operation.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function test_registration_rejects_invalid_reasons_and_non_initial_versions(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $definition = new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module,
            'module.invalid-version',
            2,
            [
                'module_id' => CanonicalIdentifier::generate()->value,
                'supported_entity_types' => ['organization'],
                'resources' => ['module.settings'],
                'actions' => ['read'],
                'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
            ],
        );

        try {
            $store->registerDraft($definition, $actor, '');
            self::fail('An empty catalogue registration reason was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('reason', strtolower($exception->getMessage()));
        }

        try {
            $store->registerDraft($definition, $actor, 'reject non-initial version');
            self::fail('A new catalogue version other than one was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('first', strtolower($exception->getMessage()));
        }
    }

    public function test_registration_is_idempotent_for_the_same_draft_and_rejects_conflicts(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $definition = new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module,
            'module.idempotent',
            1,
            [
                'module_id' => CanonicalIdentifier::generate()->value,
                'supported_entity_types' => ['organization'],
                'resources' => ['module.settings'],
                'actions' => ['read'],
                'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
            ],
        );

        $first = $store->registerDraft($definition, $actor, 'register idempotent module');
        self::assertSame($first->value, $store->registerDraft($definition, $actor, 'repeat idempotent module')->value);

        try {
            $store->registerDraft(new CommercialCatalogueDefinition(
                CommercialCatalogueRecordType::Module,
                'module.idempotent',
                1,
                [
                    'module_id' => CanonicalIdentifier::generate()->value,
                    'supported_entity_types' => ['organization'],
                    'resources' => ['module.other'],
                    'actions' => ['read'],
                    'bindings' => [['resource' => 'module.other', 'action' => 'read']],
                ],
            ), $actor, 'reject conflicting module definition');
            self::fail('A conflicting catalogue definition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('conflicts', strtolower($exception->getMessage()));
        }
    }

    public function test_creates_a_new_immutable_version_and_allows_only_draft_edits(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $first = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::PriceBook, 'default.price-book', 1,
            ['product_reference' => 'service-provider.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'base.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2027-01-01T00:00:00+00:00', 'valid_until' => '2028-01-01T00:00:00+00:00',
                ]]],
        ), $actor, 'register price book contract');
        $second = $store->registerNextDraftVersion(CommercialCatalogueRecordType::PriceBook, 'default.price-book',
            ['product_reference' => 'service-provider.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'base.monthly.v2', 'currency' => 'INR', 'amount_minor' => 1200,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2029-01-01T00:00:00+00:00',
                ]]], $actor, 'create price book version');

        $secondVersion = DB::table('commercial_catalogue_versions')->where('id', $second->value)->value('version');
        if (is_string($secondVersion)) {
            $secondVersion = (int) $secondVersion;
        }
        self::assertSame(2, $secondVersion);
        self::assertSame(2, $store->editDraftVersion($second, 1, ['product_reference' => 'service-provider.base', 'product_version' => 1,
            'commercial_context_reference' => 'main.portal', 'prices' => [[
                'price_reference' => 'base.monthly.v2-reviewed', 'currency' => 'INR', 'amount_minor' => 1200,
                'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2029-01-01T00:00:00+00:00',
            ]]], $actor, 'revise draft price book'));
        $firstVersion = DB::table('commercial_catalogue_versions')->where('id', $first->value)->value('version');
        if (is_string($firstVersion)) {
            $firstVersion = (int) $firstVersion;
        }
        self::assertSame(1, $firstVersion);
    }

    public function test_version_operations_reject_missing_stale_and_terminal_records(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $definition = [
            'module_id' => CanonicalIdentifier::generate()->value,
            'supported_entity_types' => ['organization'],
            'resources' => ['module.settings'],
            'actions' => ['read'],
            'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
        ];

        try {
            $store->registerNextDraftVersion(CommercialCatalogueRecordType::Module, 'missing.module', $definition,
                $actor, 'reject missing catalogue version');
            self::fail('A version was created for a missing catalogue.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('unavailable', strtolower($exception->getMessage()));
        }

        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module,
            'module.terminal',
            1,
            $definition,
        ), $actor, 'register terminal module');

        try {
            $store->editDraftVersion($version, 2, $definition, $actor, 'reject stale edit');
            self::fail('A stale draft revision was edited.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('unavailable', strtolower($exception->getMessage()));
        }

        self::assertSame(2, $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish terminal module'));

        try {
            $store->editDraftVersion($version, 2, $definition, $actor, 'reject published edit');
            self::fail('A published catalogue version was edited.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('unavailable', strtolower($exception->getMessage()));
        }

        try {
            $store->transitionVersion($version, 2, CommercialCatalogueVersionState::Published,
                $actor, 'reject repeated publication');
            self::fail('A published catalogue version transitioned again.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('transition', strtolower($exception->getMessage()));
        }
    }

    public function test_price_book_accepts_versioned_inr_terms_without_selecting_or_charging_them(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::PriceBook, 'default.price-book', 1,
            ['product_reference' => 'service-provider.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'base.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2027-01-01T00:00:00+00:00', 'valid_until' => '2028-01-01T00:00:00+00:00',
                ]]],
        ), $actor, 'register configured price book contract');

        self::assertSame('draft', DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('state'));
        self::assertSame(1, DB::table('commercial_catalogue_history')->where('version_id', $version->value)->count());
    }

    public function test_registers_a_versioned_commercial_policy_without_executable_rules(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::CommercialPolicy, 'provider.commission-policy', 1,
            [
                'model' => 'commission', 'product_references' => ['service-provider.base'],
                'provider_agreement_references' => ['provider.agreement.v1'],
                'eligibility_references' => ['provider.sale.eligible'], 'term_references' => ['commission.terms.v1'],
            ],
        ), $actor, 'register typed commercial policy contract');

        self::assertSame('draft', DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('state'));
        self::assertSame(1, DB::table('commercial_catalogue_history')->where('version_id', $version->value)->count());
    }

    public function test_registers_named_capacity_contract_without_assigning_a_limit_or_grant(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Capacity, 'storage.unified', 1,
            [
                'kind' => 'storage.unified', 'measurement_reference' => 'storage.logical.aggregate',
                'reservation_reference' => 'storage.capacity.reservation', 'restriction_references' => ['storage.fail.closed'],
            ],
        ), $actor, 'register named capacity contract');

        self::assertSame('draft', DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('state'));
        self::assertSame(1, DB::table('commercial_catalogue_history')->where('version_id', $version->value)->count());
    }

    public function test_product_and_price_book_reject_unsupported_or_ambiguous_configuration(): void
    {
        try {
            new CommercialCatalogueDefinition(CommercialCatalogueRecordType::Product, 'invalid.product', 1, [
                'family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => ['unsupported'],
                'restriction_references' => [], 'override_references' => [],
            ]);
            self::fail('An unsupported add-on type was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('add-on', strtolower($exception->getMessage()));
        }

        try {
            new CommercialCatalogueDefinition(CommercialCatalogueRecordType::PriceBook, 'invalid.price-book', 1, [
                'product_reference' => 'service-provider.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'base.monthly.v1', 'currency' => 'USD', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2027-01-01T00:00:00+00:00',
                ]],
            ]);
            self::fail('An unsupported or reversed price term was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('currency', strtolower($exception->getMessage()));
        }

        try {
            new CommercialCatalogueDefinition(CommercialCatalogueRecordType::PriceBook, 'invalid.reversed-price', 1, [
                'product_reference' => 'service-provider.base', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'base.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2028-01-01T00:00:00+00:00', 'valid_until' => '2027-01-01T00:00:00+00:00',
                ]],
            ]);
            self::fail('A reversed price validity window was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('validity', strtolower($exception->getMessage()));
        }

        try {
            new CommercialCatalogueDefinition(CommercialCatalogueRecordType::CommercialPolicy, 'invalid.policy', 1, [
                'model' => 'arbitrary_formula', 'product_references' => [], 'provider_agreement_references' => [],
                'eligibility_references' => [], 'term_references' => [],
            ]);
            self::fail('An unsupported commercial policy model was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('model', strtolower($exception->getMessage()));
        }

        try {
            new CommercialCatalogueDefinition(CommercialCatalogueRecordType::Capacity, 'invalid.capacity', 1, [
                'kind' => 'arbitrary.capacity', 'measurement_reference' => 'storage.logical.aggregate',
                'reservation_reference' => 'storage.capacity.reservation', 'restriction_references' => [],
            ]);
            self::fail('An unsupported capacity kind was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('kind', strtolower($exception->getMessage()));
        }
    }

    public function test_typed_entitlements_reject_executable_content_and_preserve_composition_metadata(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Entitlement, 'storage.capacity', 1,
            ['value_type' => 'integer', 'unit' => 'byte', 'context' => 'organization', 'composition' => 'maximum'],
        ), $actor, 'register typed entitlement contract');

        $storedDefinition = DB::table('commercial_catalogue_versions')->where('id', $version->value)->value('definition');
        self::assertIsString($storedDefinition);
        self::assertSame(
            ['value_type' => 'integer', 'unit' => 'byte', 'context' => 'organization', 'composition' => 'maximum'],
            json_decode($storedDefinition, true),
        );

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
        $catalogueId = DB::table('commercial_catalogues')->where('stable_reference', 'module.core')->value('id');
        self::assertIsString($catalogueId);
        $catalogue = CanonicalIdentifier::fromString($catalogueId);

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

    public function test_price_book_publication_requires_an_existing_product_version(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::PriceBook, 'unbound.price-book', 1,
            ['product_reference' => 'missing.product', 'product_version' => 1,
                'commercial_context_reference' => 'main.portal', 'prices' => [[
                    'price_reference' => 'missing.monthly.v1', 'currency' => 'INR', 'amount_minor' => 1000,
                    'billing_interval_reference' => 'monthly', 'eligibility_reference' => 'main.portal.sale',
                    'valid_from' => '2027-01-01T00:00:00+00:00', 'valid_until' => '2028-01-01T00:00:00+00:00',
                ]]],
        ), $actor, 'register unbound price book draft');

        try {
            $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
                $actor, 'reject unbound price book publication');
            self::fail('An unbound price book was published.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('product version', strtolower($exception->getMessage()));
        }

        $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'missing.product', 1,
            ['family' => 'service_provider', 'module_references' => ['module.core'], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register referenced product');
        self::assertSame(2, $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish bound price book'));
    }

    public function test_product_publication_requires_registered_module_entitlement_and_capacity_references(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'referenced.product', 1,
            ['family' => 'service_provider', 'module_references' => ['module.missing'],
                'entitlement_references' => [], 'capacity_references' => [], 'compatibility_references' => [],
                'allowed_addon_types' => [], 'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register product with missing module reference');

        try {
            $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
                $actor, 'reject product with missing module reference');
            self::fail('A product with a missing module reference was published.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('module reference', strtolower($exception->getMessage()));
        }

        $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module, 'module.missing', 1, [
                'module_id' => CanonicalIdentifier::generate()->value,
                'supported_entity_types' => ['organization'], 'resources' => ['module.settings'],
                'actions' => ['read'], 'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
            ],
        ), $actor, 'register referenced module');
        self::assertSame(2, $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish product with registered module'));
    }

    public function test_archived_catalogue_cannot_publish_a_remaining_draft_version(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module, 'archived.module', 1, [
                'module_id' => CanonicalIdentifier::generate()->value,
                'supported_entity_types' => ['organization'], 'resources' => ['module.settings'],
                'actions' => ['read'], 'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
            ],
        ), $actor, 'register module before archival');
        $catalogueId = DB::table('commercial_catalogues')->where('stable_reference', 'archived.module')->value('id');
        self::assertIsString($catalogueId);
        $catalogue = CanonicalIdentifier::fromString($catalogueId);

        self::assertSame(2, $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Archived,
            $actor, 'archive module catalogue'));
        try {
            $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
                $actor, 'reject publication after archival');
            self::fail('An archived catalogue version was published.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('archived', strtolower($exception->getMessage()));
        }
    }

    public function test_catalogue_state_transitions_allow_reactivation_but_not_archived_reactivation(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialCatalogueDefinitionStore($this);
        $version = $store->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Module,
            'stateful.module',
            1,
            [
                'module_id' => CanonicalIdentifier::generate()->value,
                'supported_entity_types' => ['organization'],
                'resources' => ['module.settings'],
                'actions' => ['read'],
                'bindings' => [['resource' => 'module.settings', 'action' => 'read']],
            ],
        ), $actor, 'register stateful module');
        $catalogueId = DB::table('commercial_catalogues')->where('stable_reference', 'stateful.module')->value('id');
        self::assertIsString($catalogueId);
        $catalogue = CanonicalIdentifier::fromString($catalogueId);

        self::assertSame(2, $store->transitionVersion($version, 1, CommercialCatalogueVersionState::Published,
            $actor, 'publish stateful module'));
        self::assertSame(2, $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active,
            $actor, 'activate stateful module'));
        self::assertSame(3, $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Inactive,
            $actor, 'deactivate stateful module'));
        self::assertSame(4, $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active,
            $actor, 'reactivate stateful module'));
        self::assertSame(5, $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Archived,
            $actor, 'archive stateful module'));

        try {
            $store->transitionCatalogue($catalogue, CommercialCatalogueRecordState::Active,
                $actor, 'reject archived reactivation');
            self::fail('An archived catalogue was reactivated.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('transition', strtolower($exception->getMessage()));
        }
    }
}
