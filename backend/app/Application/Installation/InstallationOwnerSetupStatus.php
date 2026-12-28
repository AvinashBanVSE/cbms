<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\CredentialSetupMode;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;

/** Secret-free progress projection for one prospective protected Owner setup. */
final readonly class InstallationOwnerSetupStatus
{
    public function __construct(
        public CanonicalIdentifier $target,
        public int $generation,
        public string $mode,
        public bool $emailVerified,
        public bool $temporaryVerified,
        public bool $otpVerified,
        public bool $passwordEstablished,
        public bool $totpEnrolled,
        public CarbonImmutable $expiresAt,
        public int $failures,
    ) {}

    public function complete(): bool
    {
        $mode = CredentialSetupMode::requireExplicit($this->mode);

        return $this->emailVerified
            && ($mode === CredentialSetupMode::Otp || $this->temporaryVerified)
            && ($mode === CredentialSetupMode::TemporaryPassword || $this->otpVerified)
            && $this->passwordEstablished
            && $this->totpEnrolled;
    }
}
