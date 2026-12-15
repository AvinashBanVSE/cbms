<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\ChannelCatalogueStore;
use App\Application\Communication\ChannelQualificationEvidenceResolver;
use App\Application\Communication\ChannelQualificationObservation;
use App\Application\Communication\ChannelQualificationProbe;
use App\Application\Communication\ChannelQualificationRequest;
use App\Application\Communication\ChannelQualificationResult;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ChannelCataloguePersistenceTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    private bool $denyQualification = false;

    private function store(?ChannelQualificationProbe $probe = null): ChannelCatalogueStore
    {
        $adapters = new ProviderAdapterRegistry;
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch,
                ProviderAdapterCapability::DeliveryEvidence, ProviderAdapterCapability::NonDeliveryEvidence],
            ProviderChannel::Sms->value => [ProviderAdapterCapability::Dispatch,
                ProviderAdapterCapability::DeliveryEvidence, ProviderAdapterCapability::NonDeliveryEvidence],
        ], $probe));

        return new ChannelCatalogueStore($this, $adapters);
    }

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        if ($operation !== 'channel_catalogue.view_history') {
            SecurityChangeFence::assertHeld();
        }
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        if ($this->denyQualification && $operation === 'channel_contract_versions.validate') {
            throw new InvalidArgumentException('Qualification authority denied.');
        }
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

    public function test_structural_effective_selection_and_catalogue_lifecycle_preserve_history_and_terminal_references(): void
    {
        $actor = CanonicalIdentifier::generate();
        $probe = new class implements ChannelQualificationProbe
        {
            public function inspect(ChannelQualificationRequest $request): ChannelQualificationObservation
            {
                $checkedAt = CarbonImmutable::now()->subMinutes(5);

                return new ChannelQualificationObservation('read_only_test_probe', ChannelQualificationResult::Qualified,
                    $checkedAt, $checkedAt->addHour(), 'fixture:effective-selection:'.$request->selectionGeneration);
            }
        };
        $store = $this->store($probe);
        $applicability = CanonicalIdentifier::generate();
        $impact = CanonicalIdentifier::generate();
        $cutoff = CanonicalIdentifier::generate();
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Protected Email'], $actor, 'register email');
        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create protected email contract');
        $store->validateVersion($contract, $actor, 'validate registered contract capability');
        self::assertSame(2, $store->publishVersion($contract, 1, $actor, 'publish immutable contract'));
        $qualification = $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test', 'structural_test',
            $actor, 'record synthetic test-only qualification observation');

        // The adapter and authority guard are test doubles; this fixture proves storage binding only, not provider qualification.
        self::assertSame(1, $store->selectEffectiveVersion($catalogue, 1, 0, $contract, 2,
            $qualification, $applicability, $impact, 'test', 'structural_test', $actor, 'select structural email contract'));
        $selection = DB::table('communication_channel_effective_contracts')->where('catalogue_id', $catalogue->value)->first();
        self::assertNotNull($selection);
        self::assertSame($contract->value, $selection->contract_version_id);
        self::assertSame(2, (int) $selection->contract_revision);
        self::assertSame(1, (int) $selection->generation);
        self::assertSame($qualification->value, $selection->qualification_evidence_id);
        self::assertSame('test', $selection->qualification_environment);
        self::assertSame('structural_test', $selection->qualification_purpose);
        $selectionHistory = DB::table('communication_channel_effective_contract_history')
            ->where('catalogue_id', $catalogue->value)->where('generation', 1)->first();
        self::assertNotNull($selectionHistory);
        self::assertSame($qualification->value, $selectionHistory->qualification_evidence_id);
        self::assertSame($qualification->value, json_decode($selectionHistory->snapshot, true, flags: JSON_THROW_ON_ERROR)['qualification_reference']);

        try {
            DB::transaction(function () use ($catalogue): void {
                DB::table('communication_channel_effective_contracts')->where('catalogue_id', $catalogue->value)->update([
                    'qualification_evidence_id' => CanonicalIdentifier::generate()->value,
                    'generation' => 2,
                    'actor_reference' => CanonicalIdentifier::generate()->value,
                    'reason' => 'attempt unqualified direct selection',
                    'updated_at' => now(),
                ]);
            });
            self::fail('PostgreSQL accepted a direct effective selection without matching qualification history.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('effective communication contract selection', strtolower($exception->getMessage()));
            self::assertSame(1, (int) DB::table('communication_channel_effective_contracts')
                ->where('catalogue_id', $catalogue->value)->value('generation'));
        }

        try {
            DB::transaction(function () use ($catalogue, $contract, $actor): void {
                $fakeEvidence = CanonicalIdentifier::generate()->value;
                $generation = 2;
                DB::table('communication_channel_effective_contract_history')->insert([
                    'id' => CanonicalIdentifier::generate()->value,
                    'catalogue_id' => $catalogue->value,
                    'generation' => $generation,
                    'action' => 'selected',
                    'contract_version_id' => $contract->value,
                    'contract_revision' => 2,
                    'qualification_evidence_id' => $fakeEvidence,
                    'qualification_environment' => 'test',
                    'qualification_purpose' => 'structural_test',
                    'actor_reference' => $actor->value,
                    'reason' => 'attempt unqualified selection history',
                    'snapshot' => json_encode([
                        'catalogue_id' => $catalogue->value,
                        'contract_version_id' => $contract->value,
                        'contract_revision' => 2,
                        'generation' => $generation,
                        'qualification_reference' => $fakeEvidence,
                        'qualification_environment' => 'test',
                        'qualification_purpose' => 'structural_test',
                    ], JSON_THROW_ON_ERROR),
                    'recorded_at' => now(),
                ]);
            });
            self::fail('PostgreSQL accepted effective history with fabricated qualification evidence.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('exact current qualification evidence', strtolower($exception->getMessage()));
            self::assertSame(1, (int) DB::table('communication_channel_effective_contract_history')
                ->where('catalogue_id', $catalogue->value)->count());
        }

        try {
            $store->selectEffectiveVersion($catalogue, 1, 0, $contract, 2,
                $qualification, $applicability, $impact, 'test', 'structural_test', $actor, 'replay stale selection');
            self::fail('A stale effective selection generation was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, (int) DB::table('communication_channel_effective_contracts')
                ->where('catalogue_id', $catalogue->value)->value('generation'));
        }
        try {
            $store->selectEffectiveVersion($catalogue, 1, 1, $contract, 1,
                $qualification, $applicability, $impact, 'test', 'structural_test', $actor, 'select stale Published revision');
            self::fail('A stale Published contract revision was selected.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, (int) DB::table('communication_channel_effective_contracts')
                ->where('catalogue_id', $catalogue->value)->value('generation'));
        }

        self::assertSame(2, $store->activate($catalogue, 1, $qualification, $applicability,
            'test', 'structural_test', $actor, 'activate structural test channel'));
        self::assertSame('active', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        self::assertSame(3, $store->deactivate($catalogue, 2, $impact, $cutoff, $actor, 'deactivate structural test channel'));
        self::assertSame('inactive', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        self::assertSame(4, $store->activate($catalogue, 3, $qualification, $applicability,
            'test', 'structural_test', $actor, 'reactivate structural test channel'));
        self::assertSame(5, $store->archive($catalogue, 4, $impact, $actor, 'archive structural test channel'));
        self::assertSame('archived', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        self::assertSame($contract->value, DB::table('communication_channel_effective_contracts')
            ->where('catalogue_id', $catalogue->value)->value('contract_version_id'));

        $history = $store->history($catalogue, $actor);
        self::assertSame(['registered', 'activated', 'deactivated', 'activated', 'archived'], array_column($history['catalogue'], 'action'));
        self::assertCount(1, $history['effective_contracts']);
        self::assertSame('channel_contract_versions.validate', $this->operations[3]);
        self::assertSame('channel_contract_versions.select_effective', $this->operations[4]);
        self::assertSame('channel_catalogue.activate', $this->operations[5]);
        self::assertSame('channel_catalogue.deactivate', $this->operations[6]);
        self::assertSame('channel_catalogue.activate', $this->operations[7]);
        self::assertSame('channel_catalogue.archive', $this->operations[8]);

        $foreignCatalogue = $store->register(ProviderChannel::Sms, ['label' => 'SMS'], $actor, 'register separate SMS channel');
        try {
            $store->activate($foreignCatalogue, 1, $qualification, $applicability, 'test', 'structural_test', $actor,
                'attempt activation without an effective version');
            self::fail('A channel without an effective Published contract was activated.');
        } catch (InvalidArgumentException) {
            self::assertSame('draft', DB::table('communication_channel_catalogues')
                ->where('id', $foreignCatalogue->value)->value('state'));
        }
        try {
            $store->selectEffectiveVersion($foreignCatalogue, 1, 0, $contract, 2,
                $qualification, $applicability, $impact, 'test', 'structural_test', $actor, 'select contract from another channel');
            self::fail('A contract from another catalogue was selected.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('communication_channel_effective_contracts')
                ->where('catalogue_id', $foreignCatalogue->value)->count());
        }
        self::assertSame(2, $store->archive($foreignCatalogue, 1, $impact, $actor, 'archive unused Draft channel'));
        self::assertSame('archived', DB::table('communication_channel_catalogues')
            ->where('id', $foreignCatalogue->value)->value('state'));

        try {
            $store->activate($catalogue, 5, $qualification, $applicability, 'test', 'structural_test', $actor,
                'attempt terminal revival');
            self::fail('An Archived channel catalogue was revived.');
        } catch (InvalidArgumentException) {
            self::assertSame('archived', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        }
    }

    public function test_registered_probe_records_exact_structural_qualification_context_without_dispatch(): void
    {
        $operations = &$this->operations;
        $probe = new class($operations) implements ChannelQualificationProbe
        {
            /** @var list<string> */
            private array $operations;

            public ?ChannelQualificationRequest $request = null;

            public bool $authorizedBeforeInspection = false;

            public int $inspectionCount = 0;

            public ChannelQualificationResult $result = ChannelQualificationResult::Qualified;

            public int $validityMinutes = 1440;

            /** @param list<string> $operations */
            public function __construct(array &$operations)
            {
                $this->operations = &$operations;
            }

            public function inspect(ChannelQualificationRequest $request): ChannelQualificationObservation
            {
                $lastOperation = $this->operations === [] ? null : $this->operations[array_key_last($this->operations)];
                $this->authorizedBeforeInspection = $lastOperation === 'channel_contract_versions.validate';
                $this->inspectionCount++;
                $this->request = $request;
                $checkedAt = CarbonImmutable::now()->subMinutes(5)->addSeconds($this->inspectionCount);

                return new ChannelQualificationObservation('read_only_check', $this->result,
                    $checkedAt, $checkedAt->addMinutes($this->validityMinutes), 'fixture:observation:'.$this->inspectionCount);
            }
        };
        $actor = CanonicalIdentifier::generate();
        $adapters = new ProviderAdapterRegistry;
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch,
                ProviderAdapterCapability::DeliveryEvidence, ProviderAdapterCapability::NonDeliveryEvidence],
            ProviderChannel::Sms->value => [ProviderAdapterCapability::Dispatch,
                ProviderAdapterCapability::DeliveryEvidence, ProviderAdapterCapability::NonDeliveryEvidence],
        ], $probe));
        $store = new ChannelCatalogueStore($this, $adapters);
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Structural qualification'], $actor,
            'register qualification fixture');
        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['dispatch'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create structural qualification contract');
        self::assertSame(2, $store->publishVersion($contract, 1, $actor, 'publish structural qualification contract'));

        // The adapter is a test double; this persisted row proves structural binding only, not external qualification.
        $evidence = $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
            $actor, 'record synthetic adapter observation');
        self::assertTrue($probe->authorizedBeforeInspection);
        self::assertSame(1, $probe->inspectionCount);
        self::assertNotNull($probe->request);
        self::assertSame(ProviderChannel::Email, $probe->request->channel);
        self::assertSame('test_sandbox', $probe->request->externalEnvironment);
        self::assertSame('protected_session', $probe->request->purpose);
        self::assertSame(1, $probe->request->selectionGeneration);
        self::assertSame('registered-recipient', $probe->request->destination);
        self::assertSame('registered-template', $probe->request->content);
        self::assertSame('qualified', DB::table('communication_channel_qualification_evidence')
            ->where('id', $evidence->value)->value('actual_result'));
        self::assertSame(0, DB::table('communication_channel_effective_contracts')->count());
        self::assertSame('draft', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));

        $resolver = new ChannelQualificationEvidenceResolver($adapters);
        $resolver->requireCurrent($evidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
            'test_sandbox', 'protected_session');
        try {
            (new ChannelQualificationEvidenceResolver(new ProviderAdapterRegistry))->requireCurrent(
                $evidence, $catalogue, $contract, 2, 1, ProviderChannel::Email, 'test_sandbox', 'protected_session',
            );
            self::fail('Qualification evidence survived withdrawal of its exact registered adapter version.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, DB::table('communication_channel_qualification_evidence')->count());
        }
        try {
            $resolver->requireCurrent($evidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
                'live', 'protected_session');
            self::fail('Evidence for a different external environment was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, DB::table('communication_channel_qualification_evidence')->count());
        }

        $probe->result = ChannelQualificationResult::NotQualified;
        $notQualifiedEvidence = $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
            $actor, 'record synthetic negative qualification observation');
        self::assertSame('not_qualified', DB::table('communication_channel_qualification_evidence')
            ->where('id', $notQualifiedEvidence->value)->value('actual_result'));
        try {
            $resolver->requireCurrent($notQualifiedEvidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
                'test_sandbox', 'protected_session');
            self::fail('A negative qualification observation was accepted for serving.');
        } catch (InvalidArgumentException) {
            self::assertSame(2, DB::table('communication_channel_qualification_evidence')->count());
        }

        $probe->result = ChannelQualificationResult::Indeterminate;
        $indeterminateEvidence = $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
            $actor, 'record synthetic indeterminate qualification observation');
        self::assertSame('indeterminate', DB::table('communication_channel_qualification_evidence')
            ->where('id', $indeterminateEvidence->value)->value('actual_result'));
        try {
            $resolver->requireCurrent($indeterminateEvidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
                'test_sandbox', 'protected_session');
            self::fail('An indeterminate qualification observation was accepted for serving.');
        } catch (InvalidArgumentException) {
            self::assertSame(3, DB::table('communication_channel_qualification_evidence')->count());
        }

        $probe->result = ChannelQualificationResult::Qualified;
        $probe->validityMinutes = 1;
        $expiredEvidence = $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
            $actor, 'record synthetic expired qualification observation');
        try {
            $resolver->requireCurrent($expiredEvidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
                'test_sandbox', 'protected_session');
            self::fail('Expired qualification evidence was accepted for serving.');
        } catch (InvalidArgumentException) {
            self::assertSame(4, DB::table('communication_channel_qualification_evidence')->count());
        }

        $this->denyQualification = true;
        try {
            $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
                $actor, 'denied qualification must not reach the adapter');
            self::fail('A qualification probe ran without owning operation authority.');
        } catch (InvalidArgumentException) {
            self::assertSame(4, $probe->inspectionCount);
            self::assertSame(4, DB::table('communication_channel_qualification_evidence')->count());
        }
        try {
            $resolver->requireCurrent($evidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
                'test_sandbox', 'ordinary_notice');
            self::fail('Evidence for a different purpose was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(4, DB::table('communication_channel_qualification_evidence')->count());
        }

        $this->denyQualification = false;
        $probe->result = ChannelQualificationResult::NotQualified;
        $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
            $actor, 'record newer negative observation for structural currentness regression');
        try {
            $resolver->requireCurrent($evidence, $catalogue, $contract, 2, 1, ProviderChannel::Email,
                'test_sandbox', 'protected_session');
            self::fail('An older qualified observation remained current after a newer negative result.');
        } catch (InvalidArgumentException) {
            self::assertSame(5, DB::table('communication_channel_qualification_evidence')->count());
        }
    }

    public function test_missing_registered_probe_cannot_create_qualification_evidence(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'No probe'], $actor, 'register no-probe fixture');
        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['dispatch'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create no-probe contract');
        $store->publishVersion($contract, 1, $actor, 'publish no-probe contract');

        try {
            $store->qualifyVersion($catalogue, 1, $contract, 2, 0, 'test_sandbox', 'protected_session',
                $actor, 'probe must be registered');
            self::fail('A provider without a registered qualification probe was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('communication_channel_qualification_evidence')->count());
            self::assertSame(0, DB::table('communication_channel_effective_contracts')->count());
        }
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
            DB::transaction(function () use ($catalogue): void {
                DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->update([
                    'state' => 'active', 'version' => 2, 'actor_reference' => CanonicalIdentifier::generate()->value,
                    'reason' => 'bypass lifecycle writer', 'updated_at' => now(),
                ]);
            });
            self::fail('Direct channel activation bypassed the lifecycle writer and evidence.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('communication', strtolower($exception->getMessage()));
            self::assertSame('draft', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        }

        try {
            $store->createVersion($catalogue, [
                'adapter_identity' => 'development.email', 'adapter_version' => 1,
                'capabilities' => ['status_inquiry'], 'destination' => 'registered-recipient', 'content' => 'registered-template',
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

    public function test_archived_catalogue_rejects_draft_contract_edit_in_writer_and_database(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = $this->store();
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Email'], $actor, 'register Email');
        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $actor, 'create draft contract');
        $store->archive($catalogue, 1, CanonicalIdentifier::generate(), $actor, 'archive Email');

        try {
            $store->editVersion($contract, 1, [
                'adapter_identity' => 'development.email',
                'adapter_version' => 1,
                'capabilities' => ['delivery_evidence'],
                'destination' => 'edited-recipient',
                'content' => 'edited-template',
            ], $actor, 'attempt archived contract edit');
            self::fail('The writer edited a Draft contract under an Archived catalogue.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('archived', strtolower($exception->getMessage()));
        }
        self::assertSame(1, (int) DB::table('communication_channel_contract_versions')
            ->where('id', $contract->value)->value('revision'));

        try {
            DB::transaction(function () use ($contract): void {
                DB::table('communication_channel_contract_versions')->where('id', $contract->value)->update([
                    'revision' => 2,
                    'actor_reference' => CanonicalIdentifier::generate()->value,
                    'reason' => 'attempt database-level archived edit',
                    'updated_at' => now(),
                ]);
            });
            self::fail('The database accepted a Draft contract edit under an Archived catalogue.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('archived channel catalogue', strtolower($exception->getMessage()));
        }
        self::assertSame(1, (int) DB::table('communication_channel_contract_versions')
            ->where('id', $contract->value)->value('revision'));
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
