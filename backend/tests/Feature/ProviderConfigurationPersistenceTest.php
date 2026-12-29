<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\RoleOwner;
use App\Application\Communication\ChannelCatalogueStore;
use App\Application\Communication\ChannelQualificationObservation;
use App\Application\Communication\ChannelQualificationProbe;
use App\Application\Communication\ChannelQualificationRequest;
use App\Application\Communication\ChannelQualificationResult;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderConfigurationDraft;
use App\Application\Communication\ProviderConfigurationKind;
use App\Application\Communication\ProviderConfigurationQualificationProbe;
use App\Application\Communication\ProviderConfigurationQualificationRequest;
use App\Application\Communication\ProviderConfigurationState;
use App\Application\Communication\ProviderConfigurationStore;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Application\Communication\RecoveryNoticeRouteAdmissionResolver;
use App\Application\Communication\RecoveryNoticeSystemPrincipal;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ProviderConfigurationPersistenceTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertContains($operation, [
            'provider_configuration.configure_draft', 'provider_configuration.activate',
            'provider_configuration.qualify', 'provider_configuration.deactivate', 'provider_configuration.archive',
            'channel_contract_versions.create_edit', 'channel_contract_versions.validate',
            'channel_contract_versions.publish', 'channel_contract_versions.select_effective',
            'channel_catalogue.activate',
        ]);
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_five_independent_provider_configuration_drafts_use_typed_guarded_history(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $adapters = $this->adapters();
        $store = new ProviderConfigurationStore($this, $adapters);
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');
        $connection = $store->registerDraft($this->connection($owner, $definition), $actor, 'register scoped connection');
        $sender = $store->registerDraft($this->sender($owner, $connection), $actor, 'register scoped sender');
        $registration = $store->registerDraft($this->registration($owner, $connection, $sender), $actor, 'register external registration');
        $contract = $this->channelContract($adapters, $actor);
        $route = $store->registerDraft($this->route($owner, $connection, $sender, $registration, $contract), $actor, 'register provider route');

        $types = [
            ProviderConfigurationKind::ProviderDefinition->value,
            ProviderConfigurationKind::ProviderConnection->value,
            ProviderConfigurationKind::SenderIdentity->value,
            ProviderConfigurationKind::ExternalRegistration->value,
            ProviderConfigurationKind::Route->value,
        ];
        sort($types);
        self::assertSame($types, DB::table('communication_provider_configurations')->orderBy('configuration_type')->pluck('configuration_type')->all());
        self::assertSame(5, DB::table('communication_provider_configuration_history')->count());
        self::assertSame(ProviderChannel::Email->value,
            DB::table('communication_provider_configurations')->where('id', $route->value)->value('channel'));
        self::assertSame(ProviderConfigurationKind::SenderIdentity->value,
            DB::table('communication_provider_configurations')->where('id', $sender->value)->value('configuration_type'));

        self::assertSame(2, $store->editDraft($route, 1, ['priority' => 2], $actor, 'revise draft route priority'));
        self::assertSame(2, (int) DB::table('communication_provider_configurations')->where('id', $route->value)->value('version'));
        self::assertSame(2, DB::table('communication_provider_configuration_history')->where('configuration_id', $route->value)->count());
        $this->expectInvalid(fn () => $store->editDraft($connection, 1,
            ['external_account_reference' => 'account-two'], $actor, 'replace semantic connection identity'));
        $this->expectInvalid(fn () => $store->editDraft($route, 1, ['priority' => 3], $actor, 'stale route revision'));
        self::assertSame(7, count($this->operations));
        self::assertEqualsCanonicalizing([
            'provider_configuration.configure_draft', 'channel_contract_versions.create_edit',
        ], array_values(array_unique($this->operations)));

        $channelContracts = new ChannelCatalogueStore($this, $adapters);
        $channelContracts->editVersion($contract['id'], 1, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['dispatch'],
            'destination' => 'revised-recipient',
            'content' => 'registered-template',
        ], $actor, 'revise route contract');
        self::assertSame(1, (int) DB::table('communication_provider_configurations')
            ->where('id', $route->value)->value('channel_contract_revision'));
        $this->expectInvalid(fn () => $store->editDraft($route, 2, ['priority' => 3], $actor, 'edit stale contract route'));
        $this->expectQueryFailure(fn () => DB::table('communication_provider_configurations')
            ->where('id', $route->value)->update(['updated_at' => now()]));
    }

    public function test_unregistered_adapters_wrong_relationships_and_unsafe_details_are_denied(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $adapters = $this->adapters();
        $store = new ProviderConfigurationStore($this, $adapters);
        $unregistered = new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderDefinition, $owner, $owner,
            'unknown.adapter@1', null, null, null, null, null, null,
            ['adapter_identity' => 'unknown.adapter', 'adapter_version' => 1]);
        $this->expectInvalid(fn () => $store->registerDraft($unregistered, $actor, 'unknown adapter'));

        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');
        $foreignReference = CanonicalIdentifier::generate();
        $invalidConnection = new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderConnection, $owner, $owner,
            'mail:connection:foreign', null, null, $foreignReference, null, null, null,
            ['external_account_reference' => 'external-account-one', 'credential_reference' => 'vault:email:one', 'credential_generation' => 1]);
        $this->expectInvalid(fn () => $store->registerDraft($invalidConnection, $actor, 'foreign provider definition'));

        $validConnection = $store->registerDraft($this->connection($owner, $definition), $actor, 'register scoped connection');
        $contract = $this->channelContract($adapters, $actor);
        $badRoute = new ProviderConfigurationDraft(ProviderConfigurationKind::Route, $owner, $owner,
            'mail:route:wrong-sender', ProviderChannel::Email, 'credential-proof', null,
            $validConnection, CanonicalIdentifier::generate(), null, ['priority' => 1], $contract['id'], $contract['revision']);
        $this->expectQueryFailure(fn () => $store->registerDraft($badRoute, $actor, 'wrong sender relationship'));

        $this->expectQueryFailure(function () use ($owner, $definition): void {
            $this->insertRaw(ProviderConfigurationKind::ProviderConnection, $owner, $definition,
                'mail:connection:unsafe', ['external_account_reference' => 'https://provider.invalid'], 'draft', true);
        });
        $this->expectQueryFailure(function () use ($owner, $definition): void {
            $this->insertRaw(ProviderConfigurationKind::ProviderConnection, $owner, $definition,
                'mail:connection:secret', ['external_account_reference' => 'account-one', 'nested' => ['api_key' => 'protected']], 'draft', true);
        });
        self::assertTrue((bool) DB::scalar('SELECT cbms_communication_contains_external_uri(?::jsonb)',
            [json_encode(['nested' => ['target' => 'custom+transport://provider.invalid']], JSON_THROW_ON_ERROR)]));
        $this->expectInvalid(fn () => new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderConnection,
            $owner, $owner, 'mail:connection:secret-key', null, null, $definition, null, null, null,
            ['external_account_reference' => 'account', 'nested' => ['API_KEY' => 'never persist']]));
        $this->expectInvalid(fn () => new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderConnection,
            $owner, $owner, 'mail:connection:no-credential-binding', null, null, $definition, null, null, null,
            ['external_account_reference' => 'account']));
        $this->expectInvalid(fn () => new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderConnection,
            $owner, $owner, 'mail:connection:stale-credential-binding', null, null, $definition, null, null, null,
            ['external_account_reference' => 'account', 'credential_reference' => 'vault:email:one', 'credential_generation' => 0]));
        self::assertSame(2, DB::table('communication_provider_configurations')->count());
        self::assertSame(2, DB::table('communication_provider_configuration_history')->count());
    }

    public function test_provider_definition_persists_exact_registration_non_applicability(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $adapters = new ProviderAdapterRegistry;
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch],
        ], externalRegistrationNotApplicableFor: [
            ['channel' => ProviderChannel::Email->value, 'purpose' => 'credential-proof'],
        ]));
        $store = new ProviderConfigurationStore($this, $adapters);

        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register scoped registration applicability');
        $details = json_decode((string) DB::table('communication_provider_configurations')->where('id', $definition->value)->value('details'),
            true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($details);
        self::assertSame([
            ['channel' => ProviderChannel::Email->value, 'purpose' => 'credential-proof'],
        ], $details['external_registration_not_applicable_for']);
    }

    public function test_database_rejects_unrecorded_draft_mutation_active_state_and_history_rewrite(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');

        $this->expectQueryFailure(fn () => DB::table('communication_provider_configurations')
            ->where('id', $definition->value)->update(['version' => 2, 'reason' => 'bypass writer']));
        $this->expectQueryFailure(fn () => DB::table('communication_provider_configurations')
            ->where('id', $definition->value)->update(['state' => 'archived', 'version' => 2]));
        $this->expectQueryFailure(fn () => DB::table('communication_provider_configuration_history')
            ->where('configuration_id', $definition->value)->update(['reason' => 'rewrite history']));
        $this->expectQueryFailure(fn () => DB::table('communication_provider_configuration_history')
            ->where('configuration_id', $definition->value)->delete());
        $this->expectQueryFailure(function () use ($owner, $definition): void {
            $this->insertRaw(ProviderConfigurationKind::ProviderConnection, $owner, $definition,
                'mail:connection:active', ['external_account_reference' => 'external-account-one'], 'active');
        });
        self::assertSame(1, DB::table('communication_provider_configurations')->count());
        self::assertSame(1, DB::table('communication_provider_configuration_history')->count());
    }

    public function test_each_independent_provider_configuration_type_can_reach_its_own_terminal_state(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $adapters = $this->adapters();
        $store = new ProviderConfigurationStore($this, $adapters);
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');
        $connection = $store->registerDraft($this->connection($owner, $definition), $actor, 'register scoped connection');
        $sender = $store->registerDraft($this->sender($owner, $connection), $actor, 'register scoped sender');
        $registration = $store->registerDraft($this->registration($owner, $connection, $sender), $actor,
            'register external registration');
        $contract = $this->channelContract($adapters, $actor);
        $route = $store->registerDraft($this->route($owner, $connection, $sender, $registration, $contract), $actor,
            'register provider route');

        foreach ([$definition, $connection, $sender, $registration, $route] as $configuration) {
            self::assertSame(2, $store->transition($configuration, 1, ProviderConfigurationState::Archived, $actor,
                'archive exact configuration'));
        }

        self::assertSame(5, DB::table('communication_provider_configurations')->where('state', 'archived')->count());
        self::assertSame(5, DB::table('communication_provider_configuration_history')->where('action', 'archived')->count());
        self::assertCount(11, $this->operations);
        self::assertSame(1, (int) DB::table('communication_channel_catalogues')->where('state', 'draft')->count());
    }

    public function test_provider_configuration_lifecycle_persists_exact_transitions_and_terminal_history(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $store = new ProviderConfigurationStore($this, $this->adapters($this->configurationProbe()));
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');
        $connection = $store->registerDraft($this->connection($owner, $definition), $actor, 'register scoped connection');

        self::assertSame(2, $store->transition($definition, 1, ProviderConfigurationState::Active, $actor,
            'activate registered adapter definition'));
        $qualification = $store->qualify($connection, 1, ProviderChannel::Email, 'sandbox', 'credential-proof',
            $actor, 'verify actual provider connection rights');
        self::assertSame(2, $store->transition($connection, 1, ProviderConfigurationState::Active, $actor,
            'activate configuration fixture', $qualification));
        self::assertSame(3, $store->transition($connection, 2, ProviderConfigurationState::Inactive, $actor,
            'deactivate configuration fixture'));
        $this->expectInvalid(fn () => $store->transition($connection, 3, ProviderConfigurationState::Active, $actor,
            'reject qualification from an earlier configuration version', $qualification));
        $qualification = $store->qualify($connection, 3, ProviderChannel::Email, 'sandbox', 'credential-proof',
            $actor, 'recheck provider connection rights');
        self::assertSame(4, $store->transition($connection, 3, ProviderConfigurationState::Active, $actor,
            'reactivate configuration fixture', $qualification));
        self::assertSame(5, $store->transition($connection, 4, ProviderConfigurationState::Archived, $actor,
            'archive configuration fixture'));
        self::assertSame('active', DB::table('communication_provider_configurations')
            ->where('id', $definition->value)->value('state'));
        self::assertSame(3, $store->transition($definition, 2, ProviderConfigurationState::Inactive, $actor,
            'deactivate provider definition'));
        self::assertSame(4, $store->transition($definition, 3, ProviderConfigurationState::Archived, $actor,
            'archive provider definition'));

        $history = DB::table('communication_provider_configuration_history')->where('configuration_id', $connection->value)
            ->orderBy('version')->get(['version', 'action', 'from_state', 'to_state']);
        self::assertSame([
            ['version' => 1, 'action' => 'registered', 'from_state' => null, 'to_state' => 'draft'],
            ['version' => 2, 'action' => 'activated', 'from_state' => 'draft', 'to_state' => 'active'],
            ['version' => 3, 'action' => 'deactivated', 'from_state' => 'active', 'to_state' => 'inactive'],
            ['version' => 4, 'action' => 'activated', 'from_state' => 'inactive', 'to_state' => 'active'],
            ['version' => 5, 'action' => 'archived', 'from_state' => 'active', 'to_state' => 'archived'],
        ], $history->map(fn (object $row): array => [
            'version' => (int) $row->version,
            'action' => $row->action,
            'from_state' => $row->from_state,
            'to_state' => $row->to_state,
        ])->all());
        $this->expectInvalid(fn () => $store->transition($connection, 5, ProviderConfigurationState::Active, $actor,
            'attempt terminal reactivation'));
        self::assertSame('archived', DB::table('communication_provider_configurations')->where('id', $connection->value)->value('state'));
        self::assertSame(11, count($this->operations));
        self::assertSame(2, DB::table('communication_provider_configuration_qualification_evidence')
            ->where('configuration_id', $connection->value)->count());
    }

    public function test_provider_configuration_cannot_activate_without_current_external_rights_evidence(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');
        $connection = $store->registerDraft($this->connection($owner, $definition), $actor, 'register scoped connection');
        self::assertSame(2, $store->transition($definition, 1, ProviderConfigurationState::Active, $actor,
            'activate registered adapter definition'));

        $this->expectInvalid(fn () => $store->qualify($connection, 1, ProviderChannel::Email, 'sandbox',
            'credential-proof', $actor, 'qualification probe is absent'));
        $this->expectInvalid(fn () => $store->transition($connection, 1, ProviderConfigurationState::Active, $actor,
            'activate without provider evidence'));
        self::assertSame('draft', DB::table('communication_provider_configurations')->where('id', $connection->value)->value('state'));
        self::assertSame(0, DB::table('communication_provider_configuration_qualification_evidence')->count());
    }

    public function test_provider_route_activation_uses_the_exact_effective_channel_qualification_binding(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $adapters = $this->adapters($this->configurationProbe(), $this->channelProbe());
        $providers = new ProviderConfigurationStore($this, $adapters);
        $definition = $providers->registerDraft($this->providerDefinition($owner), $actor, 'register route adapter');
        $connection = $providers->registerDraft($this->connection($owner, $definition), $actor, 'register route connection');
        $this->assertCurrentTransition($providers, $definition, $actor, null, 'activate route adapter');
        $connectionEvidence = $providers->qualify($connection, 1, ProviderChannel::Email, 'provider_sandbox',
            'credential-proof', $actor, 'qualify route connection');
        $this->assertCurrentTransition($providers, $connection, $actor, $connectionEvidence, 'activate route connection');
        $sender = $providers->registerDraft($this->sender($owner, $connection), $actor, 'register route sender');
        $senderEvidence = $providers->qualify($sender, 1, ProviderChannel::Email, 'provider_sandbox',
            'credential-proof', $actor, 'qualify route sender');
        $this->assertCurrentTransition($providers, $sender, $actor, $senderEvidence, 'activate route sender');
        $registration = $providers->registerDraft($this->registration($owner, $connection, $sender), $actor,
            'register route external registration');
        $registrationEvidence = $providers->qualify($registration, 1, ProviderChannel::Email, 'provider_sandbox',
            'credential-proof', $actor, 'qualify route registration');
        $this->assertCurrentTransition($providers, $registration, $actor, $registrationEvidence,
            'activate route registration');
        $channels = new ChannelCatalogueStore($this, $adapters);
        $catalogue = $channels->register(ProviderChannel::Email, ['label' => 'Route qualification fixture'], $actor,
            'register route channel');
        $contract = $channels->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['dispatch'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create route channel contract');
        $channels->validateVersion($contract, $actor, 'validate route channel contract');
        self::assertSame(2, $channels->publishVersion($contract, 1, $actor, 'publish route channel contract'));
        $channelEvidence = $channels->qualifyVersion($catalogue, 1, $contract, 2, 0, 'channel_sandbox',
            'credential-proof', $actor, 'qualify route channel contract');
        $channels->selectEffectiveVersion($catalogue, 1, 0, $contract, 2, $channelEvidence,
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'channel_sandbox',
            'credential-proof', $actor, 'select route channel contract');
        $channels->activate($catalogue, 1, $channelEvidence, CanonicalIdentifier::generate(),
            'channel_sandbox', 'credential-proof', $actor, 'activate qualified route channel');

        $channelContract = ['id' => $contract, 'revision' => 2];
        $route = $providers->registerDraft($this->route($owner, $connection, $sender, $registration, $channelContract),
            $actor, 'register qualified route');
        $qualificationCount = DB::table('communication_provider_configuration_qualification_evidence')
            ->where('configuration_id', $route->value)->count();
        $this->expectInvalid(fn () => $providers->qualify($route, 1, ProviderChannel::Email, 'provider_sandbox',
            'credential-proof', $actor, 'reject route qualification outside selected channel environment'));
        self::assertSame($qualificationCount, DB::table('communication_provider_configuration_qualification_evidence')
            ->where('configuration_id', $route->value)->count());
        $routeEvidence = $providers->qualify($route, 1, ProviderChannel::Email, 'channel_sandbox',
            'credential-proof', $actor, 'qualify route in selected channel environment');

        $nextChannelEvidence = $channels->qualifyVersion($catalogue, 2, $contract, 2, 1, 'channel_secondary_sandbox',
            'credential-proof', $actor, 'requalify selected channel in a separate environment');
        self::assertSame(2, $channels->selectEffectiveVersion($catalogue, 2, 1, $contract, 2, $nextChannelEvidence,
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'channel_secondary_sandbox',
            'credential-proof', $actor, 'select requalified channel environment'));
        self::assertSame('draft', DB::table('communication_provider_configurations')->where('id', $route->value)->value('state'));
        $routeRow = DB::table('communication_provider_configurations')->where('id', $route->value)->first();
        self::assertNotNull($routeRow);
        $routeSnapshot = [
            'id' => $routeRow->id,
            'configuration_type' => $routeRow->configuration_type,
            'owner_kind' => $routeRow->owner_kind,
            'owner_id' => $routeRow->owner_id,
            'context_kind' => $routeRow->context_kind,
            'context_id' => $routeRow->context_id,
            'semantic_key' => $routeRow->semantic_key,
            'channel' => $routeRow->channel,
            'purpose' => $routeRow->purpose,
            'provider_definition_id' => $routeRow->provider_definition_id,
            'connection_id' => $routeRow->connection_id,
            'sender_identity_id' => $routeRow->sender_identity_id,
            'external_registration_id' => $routeRow->external_registration_id,
            'channel_contract_version_id' => $routeRow->channel_contract_version_id,
            'channel_contract_revision' => (int) $routeRow->channel_contract_revision,
            'state' => 'active',
            'version' => 2,
            'details' => json_decode((string) $routeRow->details, true, flags: JSON_THROW_ON_ERROR),
        ];
        try {
            DB::transaction(function () use ($route, $actor, $routeSnapshot): void {
                DB::table('communication_provider_configuration_history')->insert([
                    'id' => CanonicalIdentifier::generate()->value,
                    'configuration_id' => $route->value,
                    'version' => 2,
                    'action' => 'activated',
                    'from_state' => 'draft',
                    'to_state' => 'active',
                    'actor_reference' => $actor->value,
                    'reason' => 'attempt activation after selected channel qualification changed',
                    'snapshot' => json_encode($routeSnapshot, JSON_THROW_ON_ERROR),
                    'recorded_at' => now(),
                ]);
                DB::table('communication_provider_configurations')->where('id', $route->value)->update([
                    'state' => 'active',
                    'version' => 2,
                    'actor_reference' => $actor->value,
                    'reason' => 'attempt activation after selected channel qualification changed',
                    'updated_at' => now(),
                ]);
            });
            self::fail('PostgreSQL accepted Route activation with a different channel qualification environment.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('selected current channel qualification', strtolower($exception->getMessage()));
            self::assertSame('draft', DB::table('communication_provider_configurations')->where('id', $route->value)->value('state'));
            self::assertSame(1, DB::table('communication_provider_configuration_history')->where('configuration_id', $route->value)->count());
        }

        $routeEvidence = $providers->qualify($route, 1, ProviderChannel::Email, 'channel_secondary_sandbox',
            'credential-proof', $actor, 'qualify route against the new selected channel evidence');
        self::assertSame(2, $providers->transition($route, 1, ProviderConfigurationState::Active, $actor,
            'activate route with exact selected channel qualification', $routeEvidence));
        self::assertSame('active', DB::table('communication_provider_configurations')->where('id', $route->value)->value('state'));
        self::assertSame($nextChannelEvidence->value, DB::table('communication_channel_effective_contracts')
            ->where('catalogue_id', DB::table('communication_channel_contract_versions')->where('id', $contract->value)->value('catalogue_id'))
            ->value('qualification_evidence_id'));
    }

    public function test_external_registration_activation_waits_for_its_bound_sender(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $adapters = $this->adapters($this->configurationProbe());
        $store = new ProviderConfigurationStore($this, $adapters);
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register code-owned adapter');
        $connection = $store->registerDraft($this->connection($owner, $definition), $actor, 'register scoped connection');
        self::assertSame(2, $store->transition($definition, 1, ProviderConfigurationState::Active, $actor,
            'activate registered adapter definition'));
        $connectionQualification = $store->qualify($connection, 1, ProviderChannel::Email, 'sandbox',
            'credential-proof', $actor, 'verify provider account rights');
        self::assertSame(2, $store->transition($connection, 1, ProviderConfigurationState::Active, $actor,
            'activate qualified provider connection', $connectionQualification));
        $this->channelContract($adapters, $actor);
        $sender = $store->registerDraft($this->sender($owner, $connection), $actor, 'register exact sender');
        $registration = $store->registerDraft($this->registration($owner, $connection, $sender), $actor,
            'register exact sender registration');
        $registrationQualification = $store->qualify($registration, 1, ProviderChannel::Email, 'sandbox',
            'credential-proof', $actor, 'verify registration rights');

        $this->expectInvalid(fn () => $store->transition($registration, 1, ProviderConfigurationState::Active, $actor,
            'activate registration before sender', $registrationQualification));
        self::assertSame('draft', DB::table('communication_provider_configurations')->where('id', $registration->value)->value('state'));

        $senderQualification = $store->qualify($sender, 1, ProviderChannel::Email, 'sandbox',
            'credential-proof', $actor, 'verify sender rights');
        self::assertSame(2, $store->transition($sender, 1, ProviderConfigurationState::Active, $actor,
            'activate qualified sender', $senderQualification));
        self::assertSame(2, $store->transition($registration, 1, ProviderConfigurationState::Active, $actor,
            'activate registration after sender', $registrationQualification));
        self::assertSame('active', DB::table('communication_provider_configurations')->where('id', $registration->value)->value('state'));
    }

    public function test_recovery_notice_admission_revalidates_a_complete_current_route_without_dispatch(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $purpose = RecoveryNoticePurposeContract::PURPOSE;
        $adapters = $this->adapters($this->configurationProbe(), $this->channelProbe());
        $providers = new ProviderConfigurationStore($this, $adapters);
        $definition = $providers->registerDraft($this->providerDefinition($owner), $actor, 'register route adapter');
        $connection = $providers->registerDraft($this->connection($owner, $definition), $actor, 'register route connection');
        $this->assertCurrentTransition($providers, $definition, $actor, null, 'activate route adapter');
        $connectionEvidence = $providers->qualify($connection, 1, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'qualify route connection');
        $this->assertCurrentTransition($providers, $connection, $actor, $connectionEvidence, 'activate route connection');
        $sender = $providers->registerDraft($this->sender($owner, $connection, $purpose), $actor, 'register route sender');
        $senderEvidence = $providers->qualify($sender, 1, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'qualify route sender');
        $this->assertCurrentTransition($providers, $sender, $actor, $senderEvidence, 'activate route sender');
        $registration = $providers->registerDraft($this->registration($owner, $connection, $sender, $purpose), $actor,
            'register route external registration');
        $registrationEvidence = $providers->qualify($registration, 1, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'qualify route registration');
        $this->assertCurrentTransition($providers, $registration, $actor, $registrationEvidence,
            'activate route registration');
        $providers->qualify($connection, 2, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'recheck active route connection');
        $providers->qualify($sender, 2, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'recheck active route sender');
        $providers->qualify($registration, 2, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'recheck active route registration');

        $channels = new ChannelCatalogueStore($this, $adapters);
        $catalogue = $channels->register(ProviderChannel::Email, ['label' => 'Recovery Notice route fixture'], $actor,
            'register Recovery Notice route channel');
        $contract = $channels->createVersion($catalogue, [
            'adapter_identity' => 'development.email', 'adapter_version' => 1,
            'capabilities' => ['dispatch'], 'destination' => 'registered-recipient', 'content' => 'registered-template',
        ], $actor, 'create Recovery Notice route contract');
        $channels->validateVersion($contract, $actor, 'validate Recovery Notice route contract');
        self::assertSame(2, $channels->publishVersion($contract, 1, $actor, 'publish Recovery Notice route contract'));
        $channelEvidence = $channels->qualifyVersion($catalogue, 1, $contract, 2, 0, 'notice_sandbox', $purpose,
            $actor, 'qualify Recovery Notice route contract');
        $channels->selectEffectiveVersion($catalogue, 1, 0, $contract, 2, $channelEvidence,
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'notice_sandbox', $purpose,
            $actor, 'select Recovery Notice route contract');
        $channels->activate($catalogue, 1, $channelEvidence, CanonicalIdentifier::generate(), 'notice_sandbox', $purpose,
            $actor, 'activate Recovery Notice route channel');
        $channelEvidence = $channels->qualifyVersion($catalogue, 2, $contract, 2, 1, 'notice_sandbox', $purpose,
            $actor, 'recheck active Recovery Notice route channel');
        $channels->selectEffectiveVersion($catalogue, 2, 1, $contract, 2, $channelEvidence,
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'notice_sandbox', $purpose,
            $actor, 'select current Recovery Notice channel qualification');

        $route = $providers->registerDraft($this->route($owner, $connection, $sender, $registration,
            ['id' => $contract, 'revision' => 2], $purpose), $actor, 'register Recovery Notice route');
        $routeEvidence = $providers->qualify($route, 1, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'qualify Recovery Notice route');
        $this->assertCurrentTransition($providers, $route, $actor, $routeEvidence, 'activate Recovery Notice route');
        $providers->qualify($route, 2, ProviderChannel::Email, 'notice_sandbox', $purpose,
            $actor, 'recheck active Recovery Notice route');
        $principal = RecoveryNoticeSystemPrincipal::fromValidatedIntent(
            RecoveryNoticePurposeContract::SOURCE_EVENT, 'main', $owner->id,
            RecoveryNoticePurposeContract::VERSION, $purpose, CanonicalIdentifier::generate(), CanonicalIdentifier::generate(),
        );

        $candidates = (new RecoveryNoticeRouteAdmissionResolver($adapters))->resolve($principal);

        self::assertCount(1, $candidates);
        self::assertSame($route->value, $candidates[0]->route->value);
        self::assertSame($purpose, $candidates[0]->purpose);
        self::assertSame('main', $candidates[0]->contextKind);
        self::assertSame($owner->id->value, $candidates[0]->contextId->value);
        self::assertSame(1, $candidates[0]->priority);
        self::assertSame(2, $candidates[0]->routeVersion);
        self::assertSame($connection->value, $candidates[0]->connectionId?->value);
        self::assertSame(2, $candidates[0]->connectionVersion);
        self::assertSame('vault:email:account-one', $candidates[0]->credentialReference);
        self::assertSame(1, $candidates[0]->credentialGeneration);
        self::assertTrue($principal->allowsDispatch());
        self::assertFalse(RecoveryNoticePurposeContract::capabilityInventory()['system_execution_principal']['live_dispatch_enabled']);
    }

    public function test_provider_configuration_writer_rejects_stale_and_incompatible_boundaries(): void
    {
        $owner = $this->mainOwner();
        $actor = CanonicalIdentifier::generate();
        $store = new ProviderConfigurationStore($this, $this->adapters($this->configurationProbe()));
        $definition = $store->registerDraft($this->providerDefinition($owner), $actor, 'register rejection fixture');

        $this->expectInvalid(fn () => $store->registerDraft($this->providerDefinition($owner), $actor,
            'reject duplicate provider identity'));
        $this->expectInvalid(fn () => $store->editDraft(CanonicalIdentifier::generate(), 1,
            ['adapter_identity' => 'development.email', 'adapter_version' => 1], $actor, 'reject missing configuration'));
        $this->expectInvalid(fn () => $store->transition(CanonicalIdentifier::generate(), 1,
            ProviderConfigurationState::Archived, $actor, 'reject missing transition'));
        $this->expectInvalid(fn () => $store->editDraft($definition, 1,
            ['adapter_identity' => 'development.email', 'adapter_version' => 1], $actor,
            'reject immutable adapter edit'));
        $this->expectInvalid(fn () => $store->transition($definition, 1, ProviderConfigurationState::Archived,
            $actor, 'reject qualification on archive', CanonicalIdentifier::generate()));

        $connection = $store->registerDraft($this->connection($owner, $definition), $actor,
            'register stale qualification fixture');
        $this->expectInvalid(fn () => $store->qualify($connection, 1, ProviderChannel::Email,
            'invalid environment!', 'credential-proof', $actor, 'reject invalid environment'));
        $this->expectInvalid(fn () => $store->qualify(CanonicalIdentifier::generate(), 1, ProviderChannel::Email,
            'sandbox', 'credential-proof', $actor, 'reject missing qualification target'));
        $this->expectInvalid(fn () => $store->qualify($definition, 1, ProviderChannel::Email,
            'sandbox', 'credential-proof', $actor, 'reject definition qualification context'));
        $this->expectInvalid(fn () => $store->qualify($connection, 2, ProviderChannel::Email,
            'sandbox', 'credential-proof', $actor, 'reject stale qualification revision'));
    }

    private function store(): ProviderConfigurationStore
    {
        return new ProviderConfigurationStore($this, $this->adapters());
    }

    private function adapters(
        ?ProviderConfigurationQualificationProbe $configurationProbe = null,
        ?ChannelQualificationProbe $channelProbe = null,
    ): ProviderAdapterRegistry {
        $adapters = new ProviderAdapterRegistry;
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch, ProviderAdapterCapability::DeliveryEvidence],
        ], qualificationProbe: $channelProbe, configurationQualificationProbe: $configurationProbe));

        return $adapters;
    }

    private function configurationProbe(): ProviderConfigurationQualificationProbe
    {
        return new class implements ProviderConfigurationQualificationProbe
        {
            private int $inspectionCount = 0;

            public function inspect(ProviderConfigurationQualificationRequest $request): ChannelQualificationObservation
            {
                $checkedAt = CarbonImmutable::now()->subMinutes(5)->addSeconds(++$this->inspectionCount);

                return new ChannelQualificationObservation(
                    'provider_scope_fixture', ChannelQualificationResult::Qualified,
                    $checkedAt, $checkedAt->addHour(), 'provider-qualification:fixture', 'provider-rights:fixture');
            }
        };
    }

    private function channelProbe(): ChannelQualificationProbe
    {
        return new class implements ChannelQualificationProbe
        {
            private int $inspectionCount = 0;

            public function inspect(ChannelQualificationRequest $request): ChannelQualificationObservation
            {
                $checkedAt = CarbonImmutable::now()->subMinutes(5)->addSeconds(++$this->inspectionCount);

                return new ChannelQualificationObservation('read_only_channel_fixture', ChannelQualificationResult::Qualified,
                    $checkedAt, $checkedAt->addHour(), 'fixture:route-channel:'.$request->selectionGeneration);
            }
        };
    }

    private function assertCurrentTransition(
        ProviderConfigurationStore $store,
        CanonicalIdentifier $configuration,
        CanonicalIdentifier $actor,
        ?CanonicalIdentifier $qualification,
        string $reason,
    ): void {
        self::assertSame(2, $store->transition($configuration, 1, ProviderConfigurationState::Active,
            $actor, $reason, $qualification));
    }

    /** @return array{id:CanonicalIdentifier,revision:int} */
    private function channelContract(ProviderAdapterRegistry $adapters, CanonicalIdentifier $actor): array
    {
        $store = new ChannelCatalogueStore($this, $adapters);
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Email'], $actor, 'register test catalogue');

        $version = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['dispatch'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create compatible route contract');

        return ['id' => $version, 'revision' => 1];
    }

    private function providerDefinition(RoleOwner $owner): ProviderConfigurationDraft
    {
        return new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderDefinition, $owner, $owner,
            'development.email@1', null, null, null, null, null, null,
            ['adapter_identity' => 'development.email', 'adapter_version' => 1]);
    }

    private function connection(RoleOwner $owner, CanonicalIdentifier $definition): ProviderConfigurationDraft
    {
        return new ProviderConfigurationDraft(ProviderConfigurationKind::ProviderConnection, $owner, $owner,
            'mail:connection:one', null, null, $definition, null, null, null,
            ['external_account_reference' => 'account-one', 'credential_reference' => 'vault:email:account-one', 'credential_generation' => 1]);
    }

    private function sender(RoleOwner $owner, CanonicalIdentifier $connection, string $purpose = 'credential-proof'): ProviderConfigurationDraft
    {
        return new ProviderConfigurationDraft(ProviderConfigurationKind::SenderIdentity, $owner, $owner,
            'mail:sender:one', ProviderChannel::Email, $purpose, null, $connection, null, null,
            ['external_identity_reference' => 'sender-one']);
    }

    private function registration(
        RoleOwner $owner,
        CanonicalIdentifier $connection,
        CanonicalIdentifier $sender,
        string $purpose = 'credential-proof',
    ): ProviderConfigurationDraft {
        return new ProviderConfigurationDraft(ProviderConfigurationKind::ExternalRegistration, $owner, $owner,
            'mail:registration:one', ProviderChannel::Email, $purpose, null, $connection, $sender, null,
            ['registration_reference' => 'registration-one']);
    }

    private function route(
        RoleOwner $owner,
        CanonicalIdentifier $connection,
        CanonicalIdentifier $sender,
        CanonicalIdentifier $registration,
        array $channelContract,
        string $purpose = 'credential-proof',
    ): ProviderConfigurationDraft {
        return new ProviderConfigurationDraft(ProviderConfigurationKind::Route, $owner, $owner,
            'mail:route:one', ProviderChannel::Email, $purpose, null, $connection, $sender, $registration,
            ['priority' => 1], $channelContract['id'], $channelContract['revision']);
    }

    private function mainOwner(): RoleOwner
    {
        $target = CanonicalIdentifier::generate();
        $portal = CanonicalIdentifier::generate();
        $set = CanonicalIdentifier::generate();
        DB::table('installation_controls')->insert([
            'target_id' => $target->value, 'state' => 'uninitialized', 'generation' => 1,
        ]);
        DB::table('ownership_sets')->insert([
            'id' => $set->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $target->value, 'ownership_set_id' => $set->value,
            'legal_name' => 'Test portal', 'legal_form' => 'Company', 'created_at' => now(),
        ]);

        return new RoleOwner('main', $portal);
    }

    /** @param array<string,mixed> $details */
    private function insertRaw(
        ProviderConfigurationKind $kind,
        RoleOwner $owner,
        CanonicalIdentifier $definition,
        string $semanticKey,
        array $details,
        string $state = 'draft',
        bool $withRegistrationHistory = false,
    ): void {
        $id = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $now = now();
        if ($withRegistrationHistory) {
            DB::table('communication_provider_configuration_history')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'configuration_id' => $id->value,
                'version' => 1,
                'action' => 'registered',
                'from_state' => null,
                'to_state' => $state,
                'actor_reference' => $actor->value,
                'reason' => 'database integrity regression',
                'snapshot' => json_encode([
                    'id' => $id->value,
                    'configuration_type' => $kind->value,
                    'owner_kind' => $owner->type,
                    'owner_id' => $owner->id->value,
                    'context_kind' => $owner->type,
                    'context_id' => $owner->id->value,
                    'semantic_key' => $semanticKey,
                    'channel' => null,
                    'purpose' => null,
                    'provider_definition_id' => $definition->value,
                    'connection_id' => null,
                    'sender_identity_id' => null,
                    'external_registration_id' => null,
                    'channel_contract_version_id' => null,
                    'channel_contract_revision' => null,
                    'state' => $state,
                    'version' => 1,
                    'details' => $details,
                ], JSON_THROW_ON_ERROR),
                'recorded_at' => $now,
            ]);
        }
        DB::table('communication_provider_configurations')->insert([
            'id' => $id->value,
            'configuration_type' => $kind->value,
            'owner_kind' => $owner->type,
            'owner_id' => $owner->id->value,
            'context_kind' => $owner->type,
            'context_id' => $owner->id->value,
            'semantic_key' => $semanticKey,
            'provider_definition_id' => $kind === ProviderConfigurationKind::ProviderConnection ? $definition->value : null,
            'channel_contract_version_id' => null,
            'channel_contract_revision' => null,
            'state' => $state,
            'version' => 1,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'actor_reference' => $actor->value,
            'reason' => 'database integrity regression',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function expectInvalid(callable $operation): void
    {
        try {
            $operation();
            self::fail('Invalid provider configuration was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    private function expectQueryFailure(callable $operation): void
    {
        try {
            DB::transaction($operation);
            self::fail('PostgreSQL accepted an invalid provider configuration mutation.');
        } catch (QueryException) {
            self::assertTrue(true);
        }
    }
}
