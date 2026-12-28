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

    public function test_complete_setup_requires_non_secret_credential_and_authenticator_evidence(): void
    {
        InstallationOwnerRecords::requireComplete((object) [
            'mode' => 'both_required',
            'email_verified_at' => '2026-12-29T00:00:00Z',
            'temporary_verified_at' => '2026-12-29T00:01:00Z',
            'otp_verified_at' => '2026-12-29T00:02:00Z',
            'password_ciphertext' => 'encrypted-password',
            'password_established_at' => '2026-12-29T00:03:00Z',
            'seed_ciphertext' => 'encrypted-seed',
            'verified_step' => 1,
            'totp_enrolled_at' => '2026-12-29T00:04:00Z',
        ]);

        self::assertTrue(true);
    }

    public function test_complete_setup_rejects_missing_credential_or_authenticator_evidence(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InstallationOwnerRecords::requireComplete((object) [
            'mode' => 'both_required',
            'email_verified_at' => '2026-12-29T00:00:00Z',
            'temporary_verified_at' => '2026-12-29T00:01:00Z',
            'otp_verified_at' => '2026-12-29T00:02:00Z',
            'password_ciphertext' => null,
            'password_established_at' => null,
            'seed_ciphertext' => 'encrypted-seed',
            'verified_step' => 1,
            'totp_enrolled_at' => '2026-12-29T00:04:00Z',
        ]);
    }

    public function test_complete_setup_rejects_empty_ciphertext_or_malformed_totp_step(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InstallationOwnerRecords::requireComplete((object) [
            'mode' => 'both_required',
            'email_verified_at' => '2026-12-29T00:00:00Z',
            'temporary_verified_at' => '2026-12-29T00:01:00Z',
            'otp_verified_at' => '2026-12-29T00:02:00Z',
            'password_ciphertext' => ' ',
            'password_established_at' => '2026-12-29T00:03:00Z',
            'seed_ciphertext' => 'encrypted-seed',
            'verified_step' => 'not-a-step',
            'totp_enrolled_at' => '2026-12-29T00:04:00Z',
        ]);
    }

    public function test_erasing_a_setup_also_releases_every_delivery_claim(): void
    {
        $erased = InstallationOwnerRecords::erase();

        self::assertSame(null, $erased['session_delivery_claimed_at']);
        self::assertSame(null, $erased['temporary_delivery_claimed_at']);
        self::assertSame(null, $erased['totp_delivery_claimed_at']);
        self::assertSame(null, $erased['email_otp_delivery_claimed_at']);
        self::assertSame(null, $erased['setup_otp_delivery_claimed_at']);
        self::assertSame(null, $erased['session_delivery_state']);
        self::assertSame(null, $erased['temporary_delivery_state']);
        self::assertSame(null, $erased['totp_delivery_state']);
        self::assertSame(null, $erased['email_otp_delivery_state']);
        self::assertSame(null, $erased['setup_otp_delivery_state']);
    }
}
