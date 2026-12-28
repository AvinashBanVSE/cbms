<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\InstallationOwnerSetupPolicy;
use App\Application\Security\CredentialSetupMode;
use App\Application\Security\PasswordPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InstallationOwnerSetupPolicyTest extends TestCase
{
    public function test_protected_owner_channel_contract_requires_email_for_temporary_password(): void
    {
        $this->expectException(InvalidArgumentException::class);
        InstallationOwnerSetupPolicy::from([
            'sessionMinutes' => 10,
            'temporaryPasswordMinutes' => 5,
            'temporaryPasswordChannel' => 'sms',
            'otpChannel' => 'sms',
            'password' => new PasswordPolicy(minimum: 15, protectedOwner: true),
        ], CredentialSetupMode::TemporaryPassword);
    }

    public function test_otp_mode_does_not_require_unused_temporary_password_policy(): void
    {
        $policy = InstallationOwnerSetupPolicy::from([
            'sessionMinutes' => 10,
            'password' => new PasswordPolicy(minimum: 15, protectedOwner: true),
        ], CredentialSetupMode::Otp);

        self::assertSame(0, $policy->temporaryPasswordMinutes);
        self::assertNull($policy->temporaryPasswordChannel);
    }
}
