<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\CredentialSetupMode;
use App\Application\Security\PasswordPolicy;
use InvalidArgumentException;

/** Validated protected-owner setup policy; no delivery or authority is granted here. */
final readonly class InstallationOwnerSetupPolicy
{
    private function __construct(
        public int $sessionMinutes,
        public int $temporaryPasswordMinutes,
        public ?string $temporaryPasswordChannel,
        public ?string $otpChannel,
        public PasswordPolicy $password,
    ) {}

    /** @param array<mixed> $policy */
    public static function from(array $policy, CredentialSetupMode $mode): self
    {
        $sessionMinutes = $policy['sessionMinutes'] ?? null;
        $temporaryPasswordMinutes = $policy['temporaryPasswordMinutes'] ?? null;
        $temporaryPasswordChannel = $policy['temporaryPasswordChannel'] ?? null;
        $otpChannel = $policy['otpChannel'] ?? null;
        $password = $policy['password'] ?? null;
        if (! is_int($sessionMinutes) || ($temporaryPasswordMinutes !== null && ! is_int($temporaryPasswordMinutes))
            || ($temporaryPasswordChannel !== null && ! is_string($temporaryPasswordChannel))
            || ($otpChannel !== null && ! is_string($otpChannel))
            || ! $password instanceof PasswordPolicy || $sessionMinutes < 1 || ! $password->protectedOwner
            || ($mode !== CredentialSetupMode::Otp
                && (! is_int($temporaryPasswordMinutes) || $temporaryPasswordMinutes < 1
                    || $temporaryPasswordChannel !== 'email'))) {
            throw new InvalidArgumentException('Protected setup policy unavailable.');
        }

        return new self($sessionMinutes, $temporaryPasswordMinutes ?? 0, $temporaryPasswordChannel, $otpChannel, $password);
    }
}
