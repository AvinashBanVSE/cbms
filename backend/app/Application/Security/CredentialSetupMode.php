<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;

/** Master §15.11.4 and Group 04 INS explicit mode selection. */
enum CredentialSetupMode: string
{
    case TemporaryPassword = 'temporary_password';
    case Otp = 'delivered_otp';
    case Both = 'both_required';

    public function ordinaryMode(): string
    {
        return match ($this) {
            self::TemporaryPassword => 'temporary',
            self::Otp => 'otp',
            self::Both => 'both',
        };
    }

    public static function requireExplicit(string $value): self
    {
        return self::tryFrom($value) ?? throw new InvalidArgumentException('Setup policy unavailable.');
    }
}
