<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Installation\InstallationReadinessEvidenceState;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\InstallationStagingReconciliation;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceAssembler;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceComponent;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProtectedInstallationReadinessEvidenceAssemblerTest extends TestCase
{
    public function test_assembler_composes_bound_non_secret_readiness_evidence(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $unboundPlan = new InstallationStagingPlan(
            $target, 'secret-one', 2, 'operator-one',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 3),
            'authorization', 'Legal', 'Private Limited', 'Trading', 'Association',
            [$owner], $account, 'owner@example.test', 'both_required', str_repeat('0', 64),
        );
        $plan = new InstallationStagingPlan(
            $target, $unboundPlan->secretId, $unboundPlan->generation, $unboundPlan->operatorReference,
            $unboundPlan->ingress, $unboundPlan->operatorAuthorization, $unboundPlan->legalName,
            $unboundPlan->legalForm, $unboundPlan->professionalName,
            $unboundPlan->professionalAssociationReference, $unboundPlan->owners,
            $unboundPlan->accountSubject, $unboundPlan->email, $unboundPlan->credentialMode,
            $unboundPlan->computedFingerprint(),
        );
        $reconciliation = new InstallationStagingReconciliation(
            $target, $plan->secretId, $plan->generation, $plan->inputFingerprint, CarbonImmutable::now(),
        );
        $components = [
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'database.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'secret-manager.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'owner.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'account.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'email.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'credential.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'mfa.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'provider.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'sender.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'configuration.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'recovery.reference'),
            new ProtectedInstallationReadinessEvidenceComponent(InstallationReadinessEvidenceState::Verified, 'audit.reference'),
        ];

        $evidence = (new ProtectedInstallationReadinessEvidenceAssembler)->assemble(
            $plan, $reconciliation,
            $components[0], $components[1], $components[2], $components[3],
            $components[4], $components[5], $components[6], $components[7],
            $components[8], $components[9], $components[10], $components[11],
            CarbonImmutable::now()->addHour(), 'installation.owner',
        );

        self::assertSame($target->value, $evidence->target->value);
        self::assertSame($plan->generation, $evidence->generation);
        self::assertSame($plan->operatorReference, $evidence->operatorReference);
        self::assertSame($plan->owners, $evidence->ownerIds);
        self::assertSame($plan->accountSubject->value, $evidence->accountSubject->value);
        self::assertSame($plan->email, $evidence->email);
        self::assertSame($plan->credentialMode, $evidence->credentialMode);
        self::assertCount(12, $evidence->states());
        self::assertSame('database.reference', $evidence->databaseReference);
        self::assertSame('secret-manager.reference', $evidence->secretManagerReference);
        self::assertSame('provider.reference', $evidence->providerRouteReference);
        self::assertSame('sender.reference', $evidence->senderReference);
        self::assertSame('configuration.reference', $evidence->configurationReference);
        self::assertSame('installation.owner', $evidence->providerPurpose);
    }

    public function test_component_rejects_control_characters_in_evidence_references(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProtectedInstallationReadinessEvidenceComponent(
            InstallationReadinessEvidenceState::Verified,
            "database\nreference",
        );
    }

    public function test_assembler_rejects_a_plan_reconciliation_mismatch_before_composition(): void
    {
        $plan = new InstallationStagingPlan(
            CanonicalIdentifier::generate(), 'secret-one', 1, 'operator-one',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1),
            'authorization', 'Legal', 'Private Limited', 'Trading', 'Association',
            [CanonicalIdentifier::generate()], CanonicalIdentifier::generate(), 'owner@example.test',
            'both_required', str_repeat('a', 64),
        );
        $reconciliation = new InstallationStagingReconciliation(
            CanonicalIdentifier::generate(), 'secret-one', 1, $plan->inputFingerprint,
            CarbonImmutable::now(),
        );

        $this->expectException(InvalidArgumentException::class);
        $component = new ProtectedInstallationReadinessEvidenceComponent(
            InstallationReadinessEvidenceState::Verified, 'evidence.reference',
        );
        (new ProtectedInstallationReadinessEvidenceAssembler)->assemble(
            $plan,
            $reconciliation,
            $component, $component, $component, $component, $component, $component,
            $component, $component, $component, $component, $component, $component,
            CarbonImmutable::now()->addMinute(),
            'installation',
        );
    }

    public function test_assembler_rejects_a_malformed_provider_purpose(): void
    {
        $plan = new InstallationStagingPlan(
            CanonicalIdentifier::generate(), 'secret-one', 1, 'operator-one',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1),
            'authorization', 'Legal', 'Private Limited', 'Trading', 'Association',
            [CanonicalIdentifier::generate()], CanonicalIdentifier::generate(), 'owner@example.test',
            'both_required', str_repeat('a', 64),
        );
        $reconciliation = new InstallationStagingReconciliation(
            $plan->target, 'secret-one', 1, $plan->inputFingerprint, CarbonImmutable::now(),
        );
        $component = new ProtectedInstallationReadinessEvidenceComponent(
            InstallationReadinessEvidenceState::Verified, 'evidence.reference',
        );

        $this->expectException(InvalidArgumentException::class);
        (new ProtectedInstallationReadinessEvidenceAssembler)->assemble(
            $plan,
            $reconciliation,
            $component, $component, $component, $component, $component, $component,
            $component, $component, $component, $component, $component, $component,
            CarbonImmutable::now()->addMinute(),
            "provider\npurpose",
        );
    }
}
