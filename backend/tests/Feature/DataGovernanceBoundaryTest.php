<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Shared\DataGovernance\CredentialCleanup;
use App\Shared\DataGovernance\DataProtection;
use App\Shared\DataGovernance\DisposalEligibility;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\FoundationRecordPurposes;
use App\Shared\DataGovernance\RecordPurpose;
use App\Shared\DataGovernance\RecordPurposeRegistry;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

final class DataGovernanceBoundaryTest extends TestCase
{
    private function purpose(?string $policy = 'registered.policy'): RecordPurpose
    {
        return new RecordPurpose('security.proof', 10, 'Security', 'Group 13 §13.01',
            'temporary authentication proof', 'sensitive', true, ['main'], 'created', $policy,
            disposalEligible: true, storage: 'protected store', access: 'security owner', acceptance: 'GF-11B', tables: ['synthetic_proofs']);
    }

    /** @return array<string, bool|null> */
    private function completeEvidence(): array
    {
        return array_fill_keys(['exact_target', 'current_version', 'authority', 'approval', 'lawful_basis',
            'retention_complete', 'preservation_clear', 'hold_absent', 'dependencies_clear',
            'copy_scope_verified', 'archive_export_satisfied', 'method_qualified', 'audit_ready'], true);
    }

    public function test_inventory_contains_only_actual_common_record_types_and_no_retention_guess(): void
    {
        $registry = FoundationRecordPurposes::common();
        $this->assertSame(5, $registry->get('execution.audit', 'main')->category);
        $this->assertNull($registry->get('capacity.pool', 'unit')->policyCode);
        $this->assertFalse($registry->get('execution.audit', 'main')->disposalEligible);
        $this->assertFalse(DisposalEligibility::eligible($registry->get('execution.audit', 'main'), $this->completeEvidence()));
        $this->expectException(InvalidArgumentException::class);
        $registry->get('unregistered.secret', 'main');
    }

    public function test_data_protection_purposes_preserve_history_without_invented_disposal_policy(): void
    {
        $registry = FoundationRecordPurposes::dataProtection();
        $history = $registry->get('data_protection.clearance.history', 'organization');
        $this->assertSame(4, $history->category);
        $this->assertNull($history->policyCode);
        $this->assertFalse(DisposalEligibility::eligible($history, $this->completeEvidence()));
        $this->assertSame(17, $registry->get('data_protection.clearance.association_review', 'organization')->category);
    }

    public function test_provider_configuration_records_are_inventoried_without_invented_disposal_policy(): void
    {
        $registry = FoundationRecordPurposes::communication();
        $configuration = $registry->get('communication.provider_configuration', 'main');
        $history = $registry->get('communication.provider_configuration_history', 'main');

        $this->assertSame(6, $configuration->category);
        $this->assertSame(['communication_provider_configurations'], $configuration->tables);
        $this->assertSame(4, $history->category);
        $this->assertSame(['communication_provider_configuration_history'], $history->tables);
        foreach ([$configuration, $history] as $purpose) {
            $this->assertSame('GF-05A '.$purpose->tables[0].' / Group 12 §§8, 16.7', $purpose->source);
            $this->assertNull($purpose->policyCode);
            $this->assertFalse($purpose->disposalEligible);
            $this->assertFalse(DisposalEligibility::eligible($purpose, $this->completeEvidence()));
        }
    }

    public function test_storage_metadata_is_registered_without_selecting_a_provider_or_retention_policy(): void
    {
        $registry = FoundationRecordPurposes::storage();
        $object = $registry->get('storage.object', 'main');
        $operation = $registry->get('storage.operation', 'organization');
        $validation = $registry->get('storage.content_validation', 'unit');

        self::assertSame(19, $object->category);
        self::assertSame(15, $operation->category);
        self::assertSame(14, $validation->category);
        self::assertSame(['object_storage_objects', 'object_storage_versions'], $object->tables);
        self::assertSame(['object_storage_versions', 'object_storage_operation_reconciliations'], $operation->tables);
        self::assertSame('provider-neutral metadata boundary', $object->storage);
        self::assertNull($object->policyCode);
        self::assertFalse($object->disposalEligible);
    }

    public function test_effective_channel_selection_and_history_have_source_derived_purposes(): void
    {
        $registry = FoundationRecordPurposes::communication();
        $selection = $registry->get('communication.channel_effective_contract', 'main');
        $history = $registry->get('communication.channel_effective_contract_history', 'main');
        $qualification = $registry->get('communication.channel_qualification_evidence', 'main');
        $providerQualification = $registry->get('communication.provider_configuration_qualification', 'main');

        $this->assertSame(6, $selection->category);
        $this->assertSame(['communication_channel_effective_contracts'], $selection->tables);
        $this->assertSame(4, $history->category);
        $this->assertSame(['communication_channel_effective_contract_history'], $history->tables);
        $this->assertSame(4, $qualification->category);
        $this->assertSame(['communication_channel_qualification_evidence'], $qualification->tables);
        $this->assertSame(['communication_provider_configuration_qualification_evidence'], $providerQualification->tables);
        foreach ([$selection, $history, $qualification, $providerQualification] as $purpose) {
            $expectedSource = match (true) {
                $purpose === $qualification => 'GF-05A communication_channel_qualification_evidence / Group 12 CPR.R014',
                $purpose === $providerQualification => 'GF-05A communication_provider_configuration_qualification_evidence / Group 12 CPR.R014',
                default => 'GF-05A '.$purpose->tables[0].' / Group 12 §§8, 16.7',
            };
            $this->assertSame($expectedSource, $purpose->source);
            $this->assertNull($purpose->policyCode);
            $this->assertFalse($purpose->disposalEligible);
            $this->assertFalse(DisposalEligibility::eligible($purpose, $this->completeEvidence()));
        }
    }

    public function test_required_recovery_communication_intent_has_sensitive_exact_record_metadata(): void
    {
        $purpose = FoundationRecordPurposes::communication()->get('communication.required_recovery_intent', 'organization');
        $this->assertSame(12, $purpose->category);
        $this->assertSame('GF-05A required_recovery_communication_intents / Group 12 §10.3', $purpose->source);
        $this->assertNull($purpose->policyCode);
        $this->assertFalse($purpose->disposalEligible);

        $registry = FoundationDataElements::registry();
        foreach (['id', 'outbox_event_id', 'account_id', 'recovery_flow_id', 'recovery_purpose', 'message_purpose', 'recorded_at'] as $field) {
            $element = $registry->get('required_recovery_communication_intents', $field);
            $this->assertSame('sensitive', $element->baseline, $field);
            $this->assertSame('foundation.required-recovery-communication-intents.'.str_replace('_', '-', $field),
                $element->identity);
        }
    }

    public function test_provider_configuration_qualification_fields_have_stable_sensitive_identities(): void
    {
        $registry = FoundationDataElements::registry();
        foreach ([
            'id', 'configuration_id', 'configuration_version', 'channel', 'external_environment', 'adapter_identity',
            'adapter_version', 'purpose', 'method', 'actual_result', 'checked_at', 'recheck_at',
            'provider_rights_reference', 'evidence_reference', 'actor_reference', 'reason', 'recorded_at',
        ] as $field) {
            $element = $registry->get('communication_provider_configuration_qualification_evidence', $field);
            $this->assertSame('sensitive', $element->baseline, $field);
            $this->assertSame('foundation.communication-provider-configuration-qualification-evidence.'.str_replace('_', '-', $field),
                $element->identity);
        }
    }

    public function test_channel_qualification_evidence_fields_have_stable_sensitive_identities(): void
    {
        $registry = FoundationDataElements::registry();
        foreach ([
            'id', 'catalogue_id', 'contract_version_id', 'contract_revision', 'selection_generation', 'channel',
            'external_environment', 'adapter_identity', 'adapter_version', 'purpose', 'method', 'actual_result',
            'checked_at', 'recheck_at', 'evidence_reference', 'actor_reference', 'reason', 'recorded_at',
        ] as $field) {
            $element = $registry->get('communication_channel_qualification_evidence', $field);
            $this->assertSame('sensitive', $element->baseline, $field);
            $this->assertSame('foundation.communication-channel-qualification-evidence.'.str_replace('_', '-', $field),
                $element->identity);
        }
    }

    public function test_effective_channel_qualification_bindings_have_stable_sensitive_identities(): void
    {
        $registry = FoundationDataElements::registry();
        foreach ([
            'communication_channel_effective_contracts' => [
                'qualification_evidence_id', 'qualification_environment', 'qualification_purpose',
            ],
            'communication_channel_effective_contract_history' => [
                'qualification_evidence_id', 'qualification_environment', 'qualification_purpose',
            ],
        ] as $table => $fields) {
            foreach ($fields as $field) {
                $element = $registry->get($table, $field);
                $this->assertSame('sensitive', $element->baseline, $table.'.'.$field);
                $this->assertSame('foundation.'.str_replace('_', '-', $table).'.'.str_replace('_', '-', $field),
                    $element->identity);
            }
        }
    }

    public function test_security_purposes_distinguish_credential_validity_from_retention(): void
    {
        $registry = FoundationRecordPurposes::security();
        $proof = $registry->get('foundation.security.otp_issue', 'organization');
        $this->assertSame(10, $proof->category);
        $this->assertTrue($proof->nonDisclosable);
        $this->assertNull($proof->policyCode);
        $this->assertFalse(DisposalEligibility::eligible($proof, $this->completeEvidence()));
        $this->assertSame(4, $registry->get('foundation.account.association_history', 'organization')->category);
    }

    public function test_every_current_application_table_has_one_source_derived_record_purpose(): void
    {
        $registry = FoundationRecordPurposes::allRegistered();
        $frameworkTables = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'sessions'];
        $physicalApplicationTables = array_values(array_diff(Schema::getTableListing(null, false), $frameworkTables));
        sort($physicalApplicationTables);
        $registeredTables = $registry->tables();
        sort($registeredTables);

        $this->assertSame($physicalApplicationTables, $registeredTables);
        foreach ($registry->all() as $purpose) {
            foreach ($purpose->tables as $table) {
                $this->assertTrue(Schema::hasTable($table), $table.' is absent from the current schema.');
            }
        }
    }

    public function test_registration_rejects_duplicate_and_inapplicable_purposes(): void
    {
        $registry = new RecordPurposeRegistry;
        $registry->register($this->purpose());
        try {
            $registry->register($this->purpose());
            $this->fail('Duplicate registration accepted.');
        } catch (InvalidArgumentException) {
            $this->assertCount(1, $registry->all());
        }
        try {
            $registry->register(new RecordPurpose('security.second_proof', 10, 'Security', 'Group 13 §13.01',
                'second temporary authentication proof', 'sensitive', true, ['main'], 'created',
                storage: 'protected store', access: 'security owner', acceptance: 'GF-11B', tables: ['synthetic_proofs']));
            $this->fail('Duplicate table binding accepted.');
        } catch (InvalidArgumentException) {
            $this->assertSame(['synthetic_proofs'], $registry->tables());
        }
        $this->expectException(InvalidArgumentException::class);
        $registry->get('security.proof', 'provider');
    }

    public function test_incomplete_inventory_metadata_cannot_be_registered(): void
    {
        $registry = new RecordPurposeRegistry;
        $this->expectException(InvalidArgumentException::class);
        $registry->register(new RecordPurpose('incomplete.record', 1, 'Identity', 'Master §5',
            'identity', 'normal', false, ['main'], 'created'));
    }

    public function test_non_disclosable_secret_never_becomes_readable_by_clearance(): void
    {
        $purpose = $this->purpose();
        $this->assertFalse(DataProtection::canDisclose($purpose, true, true));
        $normal = new RecordPurpose('business.name', 1, 'Identity', 'Master §5', 'name', 'normal', false,
            ['main'], 'created');
        $this->assertFalse(DataProtection::canDisclose($normal, false, true));
        $this->assertTrue(DataProtection::canDisclose($normal, true, false));
        $sensitive = new RecordPurpose('business.private', 1, 'Identity', 'Group 10', 'private', 'sensitive', false,
            ['main'], 'created');
        $this->assertFalse(DataProtection::canDisclose($sensitive, true, false));
        $this->assertTrue(DataProtection::canDisclose($sensitive, true, true));
        $this->assertSame('sensitive', DataProtection::effective('sensitive', 'normal'));
        $this->assertSame('sensitive', DataProtection::effective('normal', 'sensitive'));
        $this->assertSame('normal', DataProtection::effective('normal', null));
    }

    public function test_unknown_classification_and_invalid_security_metadata_fail_closed(): void
    {
        try {
            DataProtection::effective('normal', 'unknown');
            $this->fail('Unknown classification accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        new RecordPurpose('security.bad', 10, 'Security', 'Group 13', 'secret', 'normal', true, ['main'], 'created');
    }

    public function test_every_disposal_gate_blocks_absence_false_or_uncertainty(): void
    {
        $evidence = $this->completeEvidence();
        $this->assertTrue(DisposalEligibility::eligible($this->purpose(), $evidence));
        foreach (array_keys($evidence) as $gate) {
            foreach ([false, null] as $failure) {
                $incomplete = $evidence;
                $incomplete[$gate] = $failure;
                $this->assertFalse(DisposalEligibility::eligible($this->purpose(), $incomplete), $gate);
            }
            $missing = $evidence;
            unset($missing[$gate]);
            $this->assertFalse(DisposalEligibility::eligible($this->purpose(), $missing), $gate);
        }
        $this->assertFalse(DisposalEligibility::eligible($this->purpose(null), $evidence));
        $noDisposal = new RecordPurpose('security.history', 4, 'Security', 'Group 13', 'history', 'sensitive', false,
            ['main'], 'business_lifetime', 'registered.policy', storage: 'protected store', access: 'security owner', acceptance: 'GF-11B');
        $this->assertFalse(DisposalEligibility::eligible($noDisposal, $evidence));
    }

    public function test_credential_validity_and_cleanup_evidence_are_independent(): void
    {
        $this->assertTrue(CredentialCleanup::proofValid(false, false, false, true));
        foreach ([[true, false, false, true], [false, true, false, true], [false, false, true, true],
            [false, false, false, false]] as $facts) {
            $this->assertFalse(CredentialCleanup::proofValid(...$facts));
        }
        $this->assertFalse(CredentialCleanup::verifierCleanupEligible(true, false, true));
        $this->assertFalse(CredentialCleanup::verifierCleanupEligible(true, true, false));
        $this->assertFalse(CredentialCleanup::verifierCleanupEligible(false, true, true));
        $this->assertFalse(CredentialCleanup::verifierCleanupEligible(true, true, true));
        $this->assertFalse(CredentialCleanup::verifierCleanupEligible(true, true, true, true, false));
        $this->assertFalse(CredentialCleanup::verifierCleanupEligible(true, true, true, false, true));
        $this->assertTrue(CredentialCleanup::verifierCleanupEligible(true, true, true, true, true));
    }
}
