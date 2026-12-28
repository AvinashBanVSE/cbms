<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\InstallationStagingReconciliation;
use App\Application\Installation\InstallationReadinessEvidenceState;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceAssembler;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceComponent;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProtectedInstallationReadinessEvidenceAssemblerTest extends TestCase
{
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
        (new ProtectedInstallationReadinessEvidenceAssembler())->assemble(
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
        (new ProtectedInstallationReadinessEvidenceAssembler())->assemble(
            $plan,
            $reconciliation,
            $component, $component, $component, $component, $component, $component,
            $component, $component, $component, $component, $component, $component,
            CarbonImmutable::now()->addMinute(),
            "provider\npurpose",
        );
    }
}
