<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Installation\InstallationOwnerSetup;
use App\Application\Installation\InstallationStagingPlan;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InstallationOwnerSetupDeliveryRecoveryTest extends TestCase
{
    public function test_delivery_resume_cannot_run_inside_an_owning_transaction(): void
    {
        $this->expectExceptionMessage('Independent setup transaction required.');

        DB::transaction(function (): void {
            app(InstallationOwnerSetup::class)->resumeDelivery($this->plan(), 'installation.temporary');
        });
    }

    public function test_otp_delivery_cannot_run_inside_an_owning_transaction(): void
    {
        $this->expectExceptionMessage('Independent setup transaction required.');

        DB::transaction(function (): void {
            app(InstallationOwnerSetup::class)->sendOtp($this->plan(), 'session', 'installation.email');
        });
    }

    private function plan(): InstallationStagingPlan
    {
        return new InstallationStagingPlan(
            CanonicalIdentifier::generate(), 'secret-id', 2,
            'operator-1', CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorization', 'Legal', 'Private Limited', 'Trade', 'Association',
            [CanonicalIdentifier::generate()], CanonicalIdentifier::generate(), 'owner@example.test',
            'temporary_password', str_repeat('a', 64),
        );
    }
}
