<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\InstallationOwnerRecords;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InstallationOwnerRecordsTest extends TestCase
{
    public function test_temporary_password_setup_requires_email_and_temporary_proof(): void
    {
        InstallationOwnerRecords::requireProofs((object) [
            'mode' => 'temporary_password',
            'email_verified_at' => '2026-12-29T00:00:00Z',
            'temporary_verified_at' => '2026-12-29T00:01:00Z',
            'otp_verified_at' => null,
        ]);
        self::assertTrue(true);
    }

    public function test_delivered_otp_setup_does_not_require_temporary_password_proof(): void
    {
        InstallationOwnerRecords::requireProofs((object) [
            'mode' => 'delivered_otp',
            'email_verified_at' => '2026-12-29T00:00:00Z',
            'temporary_verified_at' => null,
            'otp_verified_at' => '2026-12-29T00:01:00Z',
        ]);
        self::assertTrue(true);
    }

    public function test_both_required_rejects_incomplete_proof_set(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InstallationOwnerRecords::requireProofs((object) [
            'mode' => 'both_required',
            'email_verified_at' => '2026-12-29T00:00:00Z',
            'temporary_verified_at' => '2026-12-29T00:01:00Z',
            'otp_verified_at' => null,
        ]);
    }
}
