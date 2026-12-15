<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\ChannelCatalogueStore;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ChannelCataloguePersistenceTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    private function store(): ChannelCatalogueStore
    {
        $adapters = new ProviderAdapterRegistry;
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::DeliveryEvidence, ProviderAdapterCapability::NonDeliveryEvidence],
            ProviderChannel::Sms->value => [ProviderAdapterCapability::DeliveryEvidence, ProviderAdapterCapability::NonDeliveryEvidence],
        ]));

        return new ChannelCatalogueStore($this, $adapters);
    }

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        if ($operation !== 'channel_catalogue.view_history') {
            SecurityChangeFence::assertHeld();
        }
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_draft_catalogue_and_contract_history_are_persisted_through_the_common_guarded_writer(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Transactional email'], $actor, 'register email catalogue');

        self::assertSame('draft', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        self::assertSame(1, DB::table('communication_channel_catalogue_history')->where('catalogue_id', $catalogue->value)->count());
        self::assertSame(2, $store->editMetadata($catalogue, 1, ['label' => 'Transactional email', 'locale' => 'en'], $actor, 'add email locale'));

        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create email contract');
        self::assertSame(1, (int) DB::table('communication_channel_contract_versions')->where('id', $contract->value)->value('version'));
        self::assertSame(2, $store->editVersion($contract, 1, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence', 'non_delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template-v2',
        ], $actor, 'revise email contract'));
        self::assertSame(3, $store->discardVersion($contract, 2, $actor, 'discard unqualified draft'));
        self::assertSame('discarded', DB::table('communication_channel_contract_versions')->where('id', $contract->value)->value('state'));

        $publishable = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template-v3',
        ], $actor, 'create publishable contract');
        $store->validateVersion($publishable, $actor, 'validate registered capability');
        self::assertSame(2, $store->publishVersion($publishable, 1, $actor, 'publish immutable contract'));
        self::assertSame('published', DB::table('communication_channel_contract_versions')->where('id', $publishable->value)->value('state'));
        $store->validateVersion($publishable, $actor, 'revalidate published contract');
        try {
            $store->editVersion($publishable, 2, [
                'adapter_identity' => 'development.email',
                'adapter_version' => 1,
                'capabilities' => ['delivery_evidence'],
                'destination' => 'replacement-recipient',
                'content' => 'registered-template-v4',
            ], $actor, 'attempt published contract mutation');
            self::fail('A published contract was editable.');
        } catch (InvalidArgumentException) {
            self::assertSame(2, (int) DB::table('communication_channel_contract_versions')
                ->where('id', $publishable->value)->value('revision'));
        }

        $history = $store->history($catalogue, $actor);
        self::assertCount(2, $history['catalogue']);
        self::assertCount(5, $history['contracts']);
        self::assertSame([
            'channel_catalogue.metadata_edit',
            'channel_contract_versions.create_edit', 'channel_contract_versions.create_edit',
            'channel_contract_versions.discard',
            'channel_contract_versions.create_edit', 'channel_contract_versions.validate',
            'channel_contract_versions.publish', 'channel_contract_versions.validate',
            'channel_catalogue.view_history',
        ], $this->operations);
    }

    public function test_invalid_provider_material_and_draft_mutation_without_history_are_rejected(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $catalogue = $store->register(ProviderChannel::Sms, ['label' => 'SMS'], $actor, 'register SMS catalogue');

        try {
            $store->editMetadata($catalogue, 1, ['endpoint' => 'https://provider.invalid'], $actor, 'attempt endpoint');
            self::fail('Provider endpoint was accepted into provider-neutral catalogue metadata.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, (int) DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('version'));
        }

        try {
            DB::transaction(function () use ($catalogue): void {
                DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->update([
                    'metadata' => json_encode(['label' => 'unrecorded edit'], JSON_THROW_ON_ERROR),
                    'version' => 2, 'actor_reference' => CanonicalIdentifier::generate()->value,
                    'reason' => 'bypass writer', 'updated_at' => now(),
                ]);
            });
            self::fail('Direct catalogue mutation bypassed the database history guard.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('communication catalogue', strtolower($exception->getMessage()));
        }

        try {
            $store->createVersion($catalogue, [
                'adapter_identity' => 'development.email', 'adapter_version' => 1,
                'capabilities' => ['dispatch'], 'destination' => 'registered-recipient', 'content' => 'registered-template',
            ], $actor, 'unsupported capability');
            self::fail('An unregistered adapter capability was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('communication_channel_contract_versions')->where('catalogue_id', $catalogue->value)->count());
        }

        try {
            $store->createVersion($catalogue, [
                'adapter_identity' => 'development.email', 'adapter_version' => 1,
                'capabilities' => ['delivery_evidence'], 'destination' => 'https://provider.invalid', 'content' => 'registered-template',
            ], $actor, 'unsafe destination');
            self::fail('A URL destination was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('communication_channel_contract_versions')->where('catalogue_id', $catalogue->value)->count());
        }
    }

    public function test_nested_provider_secrets_are_rejected_by_the_writer_and_canonical_postgresql_guards(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Email'], $actor, 'register channel');

        try {
            $store->editMetadata($catalogue, 1, ['display' => ['transport' => ['API_KEY' => 'must-not-persist']]],
                $actor, 'attempt nested key');
            self::fail('The application writer accepted a nested provider secret.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, (int) DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('version'));
        }

        $this->assertConstraintRejects('communication_catalogue_shape', static function () use ($actor): void {
            DB::table('communication_channel_catalogues')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'channel' => ProviderChannel::WhatsApp->value,
                'state' => 'draft',
                'metadata' => json_encode(['nested' => [['auth' => ['password' => 'must-not-persist']]]], JSON_THROW_ON_ERROR),
                'version' => 1,
                'actor_reference' => $actor->value,
                'reason' => 'database guard regression',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintRejects('communication_catalogue_history_shape', function () use ($catalogue, $actor): void {
            DB::table('communication_channel_catalogue_history')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'catalogue_id' => $catalogue->value,
                'version' => 99,
                'action' => 'registered',
                'from_state' => null,
                'to_state' => 'draft',
                'actor_reference' => $actor->value,
                'reason' => 'database guard regression',
                'snapshot' => json_encode(['metadata' => ['nested' => ['private_key' => 'must-not-persist']]], JSON_THROW_ON_ERROR),
                'recorded_at' => now(),
            ]);
        });

        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create safe contract');

        $this->assertConstraintRejects('communication_contract_version_shape', function () use ($catalogue, $actor): void {
            DB::table('communication_channel_contract_versions')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'catalogue_id' => $catalogue->value,
                'version' => 99,
                'revision' => 1,
                'state' => 'draft',
                'contract' => json_encode(['nested' => ['credential' => ['token' => 'must-not-persist']]], JSON_THROW_ON_ERROR),
                'actor_reference' => $actor->value,
                'reason' => 'database guard regression',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintRejects('communication_contract_history_shape', function () use ($contract, $actor): void {
            DB::table('communication_channel_contract_history')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'contract_version_id' => $contract->value,
                'revision' => 99,
                'action' => 'created',
                'from_state' => null,
                'to_state' => 'draft',
                'actor_reference' => $actor->value,
                'reason' => 'database guard regression',
                'snapshot' => json_encode(['contract' => ['connection' => ['endpoint' => 'https://must-not-persist.invalid']]], JSON_THROW_ON_ERROR),
                'recorded_at' => now(),
            ]);
        });
    }

    /** @param callable(): mixed $write */
    private function assertConstraintRejects(string $constraint, callable $write): void
    {
        try {
            DB::transaction(static fn () => $write());
            self::fail('PostgreSQL accepted protected communication material.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString($constraint, strtolower($exception->getMessage()));
        }
    }
}
