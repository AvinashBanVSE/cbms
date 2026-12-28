<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\InstallationOwnerSetupStatus;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class InstallationOwnerSetupStatusTest extends TestCase
{
    public function test_status_reports_complete_temporary_password_setup_without_secret_material(): void
    {
        $status = new InstallationOwnerSetupStatus(
            CanonicalIdentifier::generate(), 4, 'temporary_password', true, true, false, true, true,
            CarbonImmutable::parse('2026-12-29T00:15:00Z'), 0,
        );

        self::assertTrue($status->complete());
        self::assertFalse($status->otpVerified);
        self::assertFalse(property_exists($status, 'session'));
        self::assertFalse(property_exists($status, 'password'));
        self::assertFalse(property_exists($status, 'totpSeed'));
    }

    public function test_status_keeps_both_required_setup_incomplete_until_both_proofs_exist(): void
    {
        $status = new InstallationOwnerSetupStatus(
            CanonicalIdentifier::generate(), 4, 'both_required', true, true, false, true, true,
            CarbonImmutable::parse('2026-12-29T00:15:00Z'), 1,
        );

        self::assertFalse($status->complete());
        self::assertSame(1, $status->failures);
    }

    public function test_status_keeps_delivered_otp_mode_independent_from_temporary_password_proof(): void
    {
        $status = new InstallationOwnerSetupStatus(
            CanonicalIdentifier::generate(), 4, 'delivered_otp', true, false, true, true, true,
            CarbonImmutable::parse('2026-12-29T00:15:00Z'), 0,
        );

        self::assertTrue($status->complete());
    }
}
