<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Read-only gate; a true result never performs or authorizes an irreversible operation. */
final class DisposalEligibility
{
    /**
     * Every current owner-domain fact must be affirmatively verified; null means unresolved.
     * Retention due, hold release and archive completion are independent facts.
     *
     * @param  array<string, bool|null>  $evidence
     */
    public static function eligible(RecordPurpose $purpose, array $evidence): bool
    {
        if ($purpose->policyCode === null || $purpose->disposalEligible === false) {
            return false;
        }
        foreach (['exact_target', 'current_version', 'authority', 'approval', 'lawful_basis', 'retention_complete',
            'preservation_clear', 'hold_absent', 'dependencies_clear', 'copy_scope_verified',
            'archive_export_satisfied', 'method_qualified', 'audit_ready'] as $gate) {
            if (($evidence[$gate] ?? null) !== true) {
                return false;
            }
        }

        return true;
    }
}
