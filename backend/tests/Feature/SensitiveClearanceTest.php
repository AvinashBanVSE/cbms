<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DatabaseEffectiveClassificationResolver;
use App\Application\DataProtection\DataProtectionChange;
use App\Application\DataProtection\DataProtectionChangeAuthority;
use App\Application\DataProtection\OrganizationClassificationGovernance;
use App\Application\DataProtection\SafeManagementProjection;
use App\Application\DataProtection\SensitiveClearanceGovernance;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\ClearanceLifecycle;
use App\Shared\DataGovernance\DataElement;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\DataProtection;
use App\Shared\DataGovernance\EffectiveClassificationResolver;
use App\Shared\DataGovernance\EffectiveClearanceResolver;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SensitiveClearanceTest extends TestCase implements DataProtectionChangeAuthority
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $governedOperations = [];

    private bool $rejectGovernance = false;

    public function authorize(DataProtectionChange $change): void
    {
        if ($this->rejectGovernance) {
            throw new InvalidArgumentException('Current management authority was withdrawn.');
        }
        $this->governedOperations[] = $change->operation;
    }

    private function context(bool $eligible = true): ClearanceContext
    {
        return new ClearanceContext('org-1', 'accounts', 'accounts.view', 'email', 'user-2', $eligible);
    }

    private function grant(
        string $id = 'grant-1', string $kind = 'user', string $subject = 'user-1',
        string $business = 'org-1', string $resource = 'accounts', string $operation = 'accounts.view',
        string $field = 'email', string $target = 'user-2', string $state = 'Active',
        string $starts = '2026-01-01T00:00:00Z', ?string $ends = null,
    ): SensitiveClearanceGrant {
        return new SensitiveClearanceGrant($id, $kind, $subject, $business, $resource, $operation,
            $field, $target, $state, new DateTimeImmutable($starts), $ends === null ? null : new DateTimeImmutable($ends));
    }

    public function test_data_element_identity_is_semantic_and_protection_only_strengthens(): void
    {
        $registry = new DataElementRegistry;
        $registry->register(new DataElement('accounts', 'email', 'normal'));
        self::assertSame('sensitive', $registry->get('accounts', 'email')->effective(['sensitive']));
        self::assertSame('normal', $registry->get('accounts', 'email')->effective());
        $renamed = new DataElement('account_records', 'primary_email', 'normal', identity: 'customer.contact-address');
        $renamedRegistry = new DataElementRegistry;
        $renamedRegistry->register($renamed);
        self::assertSame('customer.contact-address', $renamedRegistry->getByIdentity('customer.contact-address')->identity);
        self::assertSame('sensitive', (new EffectiveClassificationResolver)->resolve($renamed, ['normal', 'sensitive']));
        $this->expectException(InvalidArgumentException::class);
        $registry->get('accounts', 'unregistered');
    }

    public function test_unresolved_applicable_classification_boundary_cannot_lower_protection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new EffectiveClassificationResolver)->resolve(new DataElement('contacts', 'email', 'normal'), [null]);
    }

    public function test_resource_record_and_field_boundaries_compose_without_peer_inheritance(): void
    {
        $registry = new DataElementRegistry;
        $registry->registerResource('contacts', 'normal');
        $registry->register(new DataElement('contacts', 'label', 'normal'));
        $registry->registerRecord('contacts', 'record-one', 'sensitive', [
            ['version' => 1, 'classification' => 'normal', 'provenance' => 'initial development definition'],
            ['version' => 2, 'classification' => 'sensitive', 'provenance' => 'approved exact Record strengthening'],
        ]);
        self::assertSame(1, $registry->resourceBaselineHistory('contacts')[0]['version']);
        self::assertSame(2, $registry->recordBaselineHistory('contacts', 'record-one')[1]['version']);
        $element = $registry->get('contacts', 'label');
        $resolver = new EffectiveClassificationResolver;
        self::assertSame('sensitive', $resolver->resolve($element, $registry->boundaries('contacts', 'record-one')));
        self::assertSame('normal', $resolver->resolve($element, $registry->boundaries('contacts', 'record-two')));
        self::assertSame('normal', $resolver->resolve($element, $registry->resourceBoundary('contacts')));
        try {
            $registry->boundaries('contacts');
            self::fail('A registered Record boundary was skipped.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $registry->registerResource('history', 'sensitive', [
            ['version' => 1, 'classification' => 'normal', 'provenance' => 'initial development definition'],
            ['version' => 2, 'classification' => 'sensitive', 'provenance' => 'approved Resource strengthening'],
        ]);
        self::assertSame(2, $registry->resourceBaselineHistory('history')[1]['version']);
        $registry->register(new DataElement('history', 'label', 'normal'));
        self::assertSame('sensitive', $resolver->resolve($registry->get('history', 'label'), $registry->resourceBoundary('history')));
    }

    public function test_development_baseline_revisions_preserve_provenance_and_current_minimum(): void
    {
        $element = new DataElement('contacts', 'email', 'sensitive', baselineHistory: [
            ['version' => 1, 'classification' => 'normal', 'provenance' => 'initial registration'],
            ['version' => 2, 'classification' => 'sensitive', 'provenance' => 'approved development change'],
        ]);
        self::assertSame(2, $element->baselineHistory[1]['version']);
        self::assertSame('sensitive', $element->effective(['normal']));
        $this->expectException(InvalidArgumentException::class);
        new DataElement('contacts', 'email', 'normal', baselineHistory: $element->baselineHistory);
    }

    public function test_safe_management_projection_rejects_independent_record_protection(): void
    {
        $registry = FoundationDataElements::registry();
        $projection = new SafeManagementProjection($registry);
        $projection->requireFields('clearance_history_projection', 'grant-one', ['version', 'event', 'state', 'recorded_at']);
        $registry->registerRecord('clearance_history_projection', 'grant-two', 'sensitive');
        $projection->requireFields('clearance_history_projection', 'grant-one', ['version']);
        $this->expectException(InvalidArgumentException::class);
        $projection->requireFields('clearance_history_projection', 'grant-two', ['version']);
    }

    public function test_foundation_inventory_uses_explicit_stable_semantic_identities(): void
    {
        $registry = FoundationDataElements::registry();
        $original = $registry->get('credential_identities', 'password_hash');
        self::assertSame('foundation.credential-identities.password-hash', $original->identity);

        // A technical schema/API rename rebinds the same meaning without changing the identity.
        $renamed = new DataElement('credential_store', 'verifier', 'sensitive', true, $original->identity);
        $renamedRegistry = new DataElementRegistry;
        $renamedRegistry->register($renamed);
        self::assertSame($original->identity, $renamedRegistry->getByIdentity($original->identity)->identity);
        self::assertSame('credential_store', $renamedRegistry->getByIdentity($original->identity)->resource);
        $identities = array_map(static fn (DataElement $element): string => $element->identity, $registry->all());
        self::assertCount(count($identities), array_unique($identities));
        self::assertCount(2, $registry->get('clearance_history_projection', 'event')->baselineHistory);
        self::assertCount(1, $registry->get('authority_history_projection', 'action')->baselineHistory);
        foreach ($registry->all() as $element) {
            self::assertContains($element->baseline, ['normal', 'sensitive']);
            self::assertNotSame('', $element->identity);
            self::assertNotSame('', $element->source);
            self::assertNotSame('', $element->use);
        }
    }

    public function test_classification_and_clearance_writers_share_an_exclusive_policy_fence(): void
    {
        config(['database.connections.clearance_race' => config('database.connections.pgsql')]);
        $second = DB::connection('clearance_race');
        $second->beginTransaction();
        try {
            AdministrativeLockout::serializeChange();
            $result = $second->selectOne(
                "SELECT pg_try_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0)) AS acquired",
            );
            self::assertFalse($result->acquired);
        } finally {
            $second->rollBack();
            DB::purge('clearance_race');
        }
    }

    public function test_restoration_reader_and_writer_fence_serializes_both_lock_orders(): void
    {
        config(['database.connections.clearance_race' => config('database.connections.pgsql')]);
        $second = DB::connection('clearance_race');
        $second->beginTransaction();
        try {
            $second->select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
            $blocked = DB::selectOne(
                "SELECT pg_try_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0)) AS acquired",
            );
            self::assertFalse($blocked->acquired);
        } finally {
            $second->commit();
        }
        $available = DB::selectOne(
            "SELECT pg_try_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0)) AS acquired",
        );
        self::assertTrue($available->acquired);
        $second->beginTransaction();
        try {
            $blocked = $second->selectOne(
                "SELECT pg_try_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0)) AS acquired",
            );
            self::assertFalse($blocked->acquired);
        } finally {
            $second->rollBack();
            DB::purge('clearance_race');
        }
    }

    public function test_organization_classification_is_exact_versioned_and_removal_preserves_history(): void
    {
        $organizationId = $this->activeOrganization();
        $targetId = CanonicalIdentifier::fromString($organizationId);
        $owner = new RoleOwner('organization', $targetId);
        $actor = $this->activeAccount();
        $element = new DataElement('contact_records', 'email_address', 'normal', identity: 'customer.contact-address',
            customerCustomizable: true);
        $registry = new DataElementRegistry;
        $registry->registerResource('contact_records', 'normal');
        $registry->register($element);
        $writer = new OrganizationClassificationGovernance($registry);
        $resolver = new DatabaseEffectiveClassificationResolver($registry);

        self::assertSame('normal', $resolver->resolve($organizationId, 'contact_records', 'email_address'));
        $registry->registerRecord('contact_records', 'protected-record', 'sensitive');
        self::assertSame('sensitive', $resolver->resolve($organizationId, 'contact_records', 'email_address', 'protected-record'));
        self::assertSame('normal', $resolver->resolve($organizationId, 'contact_records', 'email_address', 'other-record'));
        self::assertSame(1, $writer->strengthen($owner, $element->identity, $targetId, 0, $actor,
            'Strengthen contact protection', $this));
        self::assertSame('sensitive', $resolver->resolve($organizationId, 'contact_records', 'email_address', 'other-record'));
        self::assertSame(2, $writer->remove($owner, $element->identity, $targetId, 1, $actor,
            'Remove additional protection', $this));
        self::assertSame('normal', $resolver->resolve($organizationId, 'contact_records', 'email_address', 'other-record'));
        self::assertSame(3, $writer->strengthen($owner, $element->identity, $targetId, 2, $actor,
            'Restore additional protection', $this));
        self::assertSame('sensitive', $resolver->resolve($organizationId, 'contact_records', 'email_address', 'other-record'));
        self::assertSame(['Strengthened', 'Removed', 'Restored'], DB::table('organization_data_classification_history')
            ->orderBy('version')->pluck('event')->all());
        self::assertSame(['classifications.customize', 'classifications.customize', 'classifications.customize'],
            $this->governedOperations);

        try {
            $writer->remove($owner, $element->identity, $targetId, 1, $actor, 'Stale removal', $this);
            self::fail('Stale classification removal was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(3, DB::table('organization_data_classifications')->value('version'));
        }
        $this->expectException(QueryException::class);
        DB::table('organization_data_classification_history')->where('version', 1)->update(['reason' => 'rewrite']);
    }

    public function test_organization_classification_rejects_ineligible_elements_targets_and_withdrawn_authority(): void
    {
        $organizationId = $this->activeOrganization();
        $targetId = CanonicalIdentifier::fromString($organizationId);
        $owner = new RoleOwner('organization', $targetId);
        $actor = $this->activeAccount();
        $registry = new DataElementRegistry;
        $registry->registerResource('contact_records', 'normal');
        $registry->registerResource('credentials', 'sensitive');
        $registry->registerResource('protected_records', 'sensitive');
        $registry->register(new DataElement('contact_records', 'email_address', 'normal', identity: 'customer.contact-address',
            customerCustomizable: true));
        $registry->register(new DataElement('credentials', 'password_hash', 'sensitive', true,
            identity: 'security.password-verifier'));
        $registry->register(new DataElement('protected_records', 'caption', 'normal',
            identity: 'customer.protected-caption', customerCustomizable: true));
        $writer = new OrganizationClassificationGovernance($registry);

        try {
            $writer->strengthen($owner, 'customer.protected-caption', $targetId, 0, $actor,
                'Already protected by Resource', $this);
            self::fail('A Sensitive Resource accepted redundant customer strengthening.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('organization_data_classifications')->count());
        }

        try {
            $writer->strengthen($owner, 'security.password-verifier', $targetId, 0, $actor, 'Invalid sensitive field', $this);
            self::fail('A non-disclosable field accepted customer classification management.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('organization_data_classifications')->count());
        }
        try {
            $this->rejectGovernance = true;
            $writer->strengthen($owner, 'customer.contact-address', $targetId, 0, $actor,
                'Authority revoked during request', $this);
            self::fail('Withdrawn classification authority was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('organization_data_classifications')->count());
        } finally {
            $this->rejectGovernance = false;
        }

        $other = $this->activeOrganization();
        try {
            $writer->strengthen($owner, 'customer.contact-address', CanonicalIdentifier::fromString($other), 0,
                $actor, 'Cross-organization target', $this);
            self::fail('Organization configuration crossed the exact owner boundary.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('organization_data_classifications')->count());
        }
        try {
            $writer->strengthen(new RoleOwner('distributor', $targetId), 'customer.contact-address', $targetId, 0,
                $actor, 'Wrong governing context', $this);
            self::fail('A unit received Organization classification authority.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('organization_data_classifications')->count());
        }
    }

    private function activeOrganization(): string
    {
        $id = CanonicalIdentifier::generate()->value;
        $professional = CanonicalIdentifier::generate()->value;
        DB::table('business_professional_identities')->insert([
            'id' => $professional, 'trading_name' => 'Classification test organization',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_entities')->insert([
            'id' => $id, 'kind' => 'organization', 'parent_organization_id' => null,
            'professional_identity_id' => $professional, 'state' => 'Draft', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $operation = CanonicalIdentifier::generate()->value;
        DB::table('business_entities')->where('id', $id)->update([
            'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'test', 'lifecycle_reason' => 'Verified classification fixture',
            'lifecycle_effective_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_foundation_session_and_credential_inventory_marks_security_material_non_disclosable(): void
    {
        $registry = FoundationDataElements::registry();
        $byResource = [];
        foreach ($registry->all() as $element) {
            $byResource[$element->resource][] = $element->field;
        }
        $projections = [
            'own_session_projection' => ['id', 'client', 'current'],
            'own_security_activity_projection' => ['id', 'event', 'session', 'recorded_at'],
            'clearance_history_projection' => ['version', 'event', 'state', 'recorded_at'],
            'classification_history_projection' => ['version', 'event', 'recorded_at'],
            'remaining_clearance_source_projection' => ['id'],
            'authority_history_projection' => ['version', 'action', 'effective_at'],
        ];
        foreach ($byResource as $resource => $fields) {
            sort($fields);
            $columns = $projections[$resource] ?? Schema::getColumnListing($resource);
            sort($columns);
            self::assertSame($columns, $fields, 'Classification inventory must exactly match '.$resource.' schema.');
        }
        self::assertSame('sensitive', $registry->get('normal_sessions', 'state')->effective());
        self::assertSame('normal', $registry->get('normal_sessions', 'client')->baseline);
        self::assertSame('sensitive', $registry->get('restricted_security_flows', 'temporary_expires_at')->baseline);
        self::assertFalse($registry->get('restricted_security_flows', 'temporary_expires_at')->nonDisclosable);
        self::assertSame('sensitive', $registry->get('totp_challenge_state', 'blocked_until')->baseline);
        self::assertSame('sensitive', $registry->get('totp_challenge_state', 'failed_attempts')->baseline);
        foreach ($registry->all() as $element) {
            if ($element->resource === 'session_security_history') {
                self::assertSame('sensitive', $element->baseline);
                self::assertSame(['security_history.view_other'], $element->clearanceOperations);
            }
        }
        self::assertTrue($registry->get('normal_sessions', 'secret_verifier')->nonDisclosable);
        self::assertTrue($registry->get('totp_authenticators', 'encrypted_secret')->nonDisclosable);
        self::assertTrue($registry->get('otp_issues', 'verifier')->nonDisclosable);
        self::assertTrue($registry->get('credential_identities', 'password_hash')->nonDisclosable);
        self::assertTrue($registry->get('retired_session_verifiers', 'verifier')->nonDisclosable);
        self::assertFalse(DataProtection::canDiscloseElement($registry->get('normal_sessions', 'secret_verifier'), 'sensitive', true, true));
        self::assertFalse(DataProtection::canDiscloseElement($registry->get('normal_sessions', 'state'), 'sensitive', true, false));
        self::assertTrue(DataProtection::canDiscloseElement($registry->get('normal_sessions', 'state'), 'sensitive', true, true));
        self::assertFalse(DataProtection::canDiscloseElement($registry->get('normal_sessions', 'state'), 'invalid', true, true));
    }

    public function test_resolver_uses_complete_direct_and_role_sources_without_partial_dimension_join(): void
    {
        $resolver = new EffectiveClearanceResolver;
        $now = new DateTimeImmutable('2026-12-12T12:00:00Z');
        $direct = $this->grant();
        $role = $this->grant('role-grant', 'role', 'role-1');
        $wrong = $this->grant('wrong-target', 'user', 'user-1', 'org-1', 'accounts', 'accounts.view', 'email', 'user-3');
        $result = $resolver->resolve($this->context(), $now, 'user-1', ['role-1'], [$direct, $role, $wrong]);
        self::assertTrue($result->eligible);
        self::assertTrue($result->sensitive);
        self::assertSame(['grant-1', 'role-grant'], $result->grantIds);

        // A different field or target cannot contribute a partial match to the exact tuple.
        $otherField = $this->grant('a', 'user', 'user-1', 'org-1', 'accounts', 'accounts.view', 'phone');
        $otherTarget = $this->grant('b', 'user', 'user-1', 'org-1', 'accounts', 'accounts.view', 'email', 'user-3');
        $composed = $resolver->resolve($this->context(), $now, 'user-1', [], [$otherField, $otherTarget]);
        self::assertFalse($composed->sensitive);
        self::assertSame([], $composed->grantIds);
    }

    public function test_ineligible_context_and_expired_or_suspended_grants_never_supply_clearance(): void
    {
        $resolver = new EffectiveClearanceResolver;
        $now = new DateTimeImmutable('2026-12-12T12:00:00Z');
        $result = $resolver->resolve($this->context(false), $now, 'user-1', [], [$this->grant()]);
        self::assertFalse($result->eligible);
        self::assertFalse($result->sensitive);
        self::assertSame([], $result->grantIds);

        foreach ([
            $this->grant(state: 'Suspended'),
            $this->grant(starts: '2027-01-01T00:00:00Z'),
            $this->grant(ends: '2026-12-12T12:00:00Z'),
        ] as $invalid) {
            self::assertFalse($resolver->resolve($this->context(), $now, 'user-1', [], [$invalid])->sensitive);
        }
    }

    public function test_clearance_governance_records_exact_authorized_history_and_rejects_self_amplification(): void
    {
        $owner = new RoleOwner('organization', CanonicalIdentifier::generate());
        $actor = CanonicalIdentifier::generate();
        $target = $this->activeAccount();
        $grantId = CanonicalIdentifier::generate();
        $grant = new SensitiveClearanceGrant($grantId->value, 'user', $target->value, $owner->id->value,
            'normal_sessions', 'sessions.view_other', 'state', $target->value, 'Active', new DateTimeImmutable, null);
        $writer = new SensitiveClearanceGovernance(FoundationDataElements::registry());

        $writer->grant($owner, $grant, $actor, 'Authorized test clearance', $this);
        self::assertSame('Active', DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->value('state'));
        self::assertSame('Granted', DB::table('sensitive_clearance_history')->where('grant_id', $grantId->value)->value('event'));
        self::assertSame(['clearances.grant'], $this->governedOperations);

        $writer->transition($owner, $grantId, 1, 'Suspended', $actor, 'Temporary restriction', $this);
        self::assertSame('Suspended', DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->value('state'));
        self::assertSame(['Granted', 'Suspended'], DB::table('sensitive_clearance_history')
            ->where('grant_id', $grantId->value)->orderBy('version')->pluck('event')->all());

        try {
            $self = $this->grant(CanonicalIdentifier::generate()->value, subject: $actor->value);
            $writer->grant($owner, $self, $actor, 'No self grant', $this);
            self::fail('Self-amplification was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('sensitive_clearance_grants')->where('subject_id', $actor->value)->count());
        }
    }

    public function test_permanent_account_termination_can_terminate_its_grant_without_active_beneficiary_check(): void
    {
        $owner = new RoleOwner('organization', CanonicalIdentifier::generate());
        $actor = CanonicalIdentifier::generate();
        $account = $this->activeAccount();
        $grantId = CanonicalIdentifier::generate();
        $grant = new SensitiveClearanceGrant($grantId->value, 'user', $account->value, $owner->id->value,
            'normal_sessions', 'sessions.view_other', 'state', $account->value, 'Active', new DateTimeImmutable, null);
        $writer = new SensitiveClearanceGovernance(FoundationDataElements::registry());
        $writer->grant($owner, $grant, $actor, 'Scoped test grant', $this);

        $version = 3;
        $operation = CanonicalIdentifier::generate();
        $at = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation->value, 'user_id' => $account->value, 'prior_state' => 'Active',
            'next_state' => 'Terminated', 'version' => $version, 'actor_reference' => 'test',
            'reason' => 'Permanent test subject termination', 'effective_at' => $at, 'recorded_at' => $at,
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => 'Terminated', 'version' => $version, 'lifecycle_operation_id' => $operation->value,
            'lifecycle_actor' => 'test', 'lifecycle_reason' => 'Permanent test subject termination', 'lifecycle_at' => $at,
        ]);

        self::assertSame(2, $writer->transition($owner, $grantId, 1, 'Terminated', $actor,
            'Automatic termination after permanent subject loss', $this));
        self::assertSame('Terminated', DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->value('state'));
        self::assertSame('Terminated', DB::table('sensitive_clearance_history')->where('grant_id', $grantId->value)
            ->orderByDesc('version')->value('event'));
    }

    public function test_suspended_grant_cannot_restore_without_current_owner_eligibility(): void
    {
        $owner = new RoleOwner('organization', CanonicalIdentifier::generate());
        $actor = CanonicalIdentifier::generate();
        $account = $this->activeAccount();
        $grantId = CanonicalIdentifier::generate();
        $grant = new SensitiveClearanceGrant($grantId->value, 'user', $account->value, $owner->id->value,
            'normal_sessions', 'sessions.view_other', 'state', $account->value, 'Active', new DateTimeImmutable, null);
        $writer = new SensitiveClearanceGovernance(FoundationDataElements::registry());
        $writer->grant($owner, $grant, $actor, 'Scoped test grant', $this);
        $writer->transition($owner, $grantId, 1, 'Suspended', $actor, 'Explicit temporary restriction', $this);

        try {
            $writer->transition($owner, $grantId, 2, 'Active', $actor, 'Attempt without readiness', $this);
            self::fail('A restore request self-certified readiness.');
        } catch (InvalidArgumentException) {
            self::assertSame(2, DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->value('version'));
        }
        self::assertSame('Suspended', DB::table('sensitive_clearance_grants')->where('id', $grantId->value)->value('state'));
    }

    private function activeAccount(): CanonicalIdentifier
    {
        $account = CanonicalIdentifier::generate();
        $operation = CanonicalIdentifier::generate();
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => $account->value.'@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_account_history')->insert([
            'operation_id' => $operation->value, 'user_id' => $account->value, 'prior_state' => 'Pending Verification',
            'next_state' => 'Active', 'version' => 2, 'actor_reference' => 'test',
            'reason' => 'Verified fixture', 'effective_at' => now(), 'recorded_at' => now(),
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => 'Active', 'email_verified' => true, 'version' => 2, 'lifecycle_operation_id' => $operation->value,
            'lifecycle_actor' => 'test', 'lifecycle_reason' => 'Verified fixture', 'lifecycle_at' => now(),
        ]);

        return $account;
    }

    public function test_exact_clearance_lifecycle_and_restoration_guards(): void
    {
        self::assertSame('Suspended', ClearanceLifecycle::transition('Active', 'Suspended', true));
        self::assertSame('Expired', ClearanceLifecycle::transition('Active', 'Expired', false, atEndTime: true));
        self::assertSame('Terminated', ClearanceLifecycle::transition('Suspended', 'Terminated', false, dependencyEnded: true));
        self::assertSame('Active', ClearanceLifecycle::transition('Suspended', 'Active', true, restorationReady: true));

        foreach ([
            fn () => ClearanceLifecycle::transition('Active', 'Revoked', false),
            fn () => ClearanceLifecycle::transition('Active', 'Expired', false),
            fn () => ClearanceLifecycle::transition('Suspended', 'Active', true),
            fn () => ClearanceLifecycle::transition('Revoked', 'Active', true, restorationReady: true),
            fn () => ClearanceLifecycle::transition('Active', 'Terminated', true, dependencyEnded: false),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Invalid transition accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[DataProvider('invalidDataElementProvider')]
    public function test_invalid_data_elements_fail_closed(string $resource, string $field, string $classification, bool $secret): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DataElement($resource, $field, $classification, $secret);
    }

    public static function invalidDataElementProvider(): array
    {
        return [
            'unknown classification' => ['accounts', 'email', 'unknown', false],
            'secret cannot be normal' => ['accounts', 'password', 'normal', true],
            'invalid semantic key' => ['Accounts', 'email', 'normal', false],
        ];
    }
}
