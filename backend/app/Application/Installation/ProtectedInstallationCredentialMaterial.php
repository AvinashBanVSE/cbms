<?php

declare(strict_types=1);

namespace App\Application\Installation;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Non-reversible credential material prepared by the canonical protected-owner
 * credential flow. This object is not a password, TOTP seed or proof itself.
 * It is deliberately separate from readiness evidence so acquisition and the
 * atomic database writer cannot be confused.
 */
final readonly class ProtectedInstallationCredentialMaterial
{
    public function __construct(
        public string $passwordHash,
        public CarbonImmutable $passwordEstablishedAt,
        public string $encryptedTotpSecret,
        public int $totpLastStep,
        public CarbonImmutable $totpEnrolledAt,
    ) {
        if (trim($passwordHash) === '' || password_get_info($passwordHash)['algoName'] === 'unknown'
            || trim($encryptedTotpSecret) === '' || $totpLastStep < 0
            || $totpLastStep > intdiv(CarbonImmutable::now()->getTimestamp(), 30)
            || $passwordEstablishedAt->isFuture() || $totpEnrolledAt->isFuture()) {
            throw new InvalidArgumentException('Protected installation credential material is unavailable.');
        }
    }
}
