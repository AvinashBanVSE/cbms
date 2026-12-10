<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Secret validity and verifier cleanup are separate from retained non-secret evidence. */
final class CredentialCleanup
{
    public static function proofValid(bool $revoked, bool $consumed, bool $expired, bool $accountEligible): bool
    {
        return ! $revoked && ! $consumed && ! $expired && $accountEligible;
    }

    /** A confirmed terminal secret may be cleared after independent non-secret evidence is retained. */
    public static function verifierCleanupEligible(bool $terminal, bool $evidenceRecorded, bool $outcomeResolved): bool
    {
        return $terminal && $evidenceRecorded && $outcomeResolved;
    }
}
