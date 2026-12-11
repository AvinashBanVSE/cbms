<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Qualified fresh operation proof, effective configuration, protected delivery and secret-free audit. */
interface IdentifierChangeBoundary
{
    /** @param array<string, string|bool|null> $proposed Exact operation input for current policy and proof binding. */
    public function verify(CanonicalIdentifier $account, CanonicalIdentifier $session, string $operation, array $proposed): void;

    public function verifyInitialProof(CanonicalIdentifier $account, CanonicalIdentifier $proof, #[SensitiveParameter] string $secret): void;

    public function stageOtp(CanonicalIdentifier $account, string $kind, string $proposedDestination, #[SensitiveParameter] string $otp): void;

    public function recordChanged(CanonicalIdentifier $account, string $kind): void;
}
