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

    /** Owner-confirmed preservation and hold status are independent from terminal credential validity. */
    public static function verifierCleanupEligible(bool $terminal, bool $evidenceRecorded, bool $outcomeResolved,
        ?bool $preservationClear = null, ?bool $holdAbsent = null): bool
    {
        return $terminal && $evidenceRecorded && $outcomeResolved && $preservationClear === true && $holdAbsent === true;
    }
}
