<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;

/** One non-secret, independently sourced readiness state and its evidence reference. */
final readonly class ProtectedInstallationReadinessEvidenceComponent
{
    public function __construct(
        public InstallationReadinessEvidenceState $state,
        public string $reference,
    ) {
        if ($reference === '' || $reference !== trim($reference) || strlen($reference) > 255
            || preg_match('/[\r\n\x00]/', $reference) === 1) {
            throw new InvalidArgumentException('Protected installation readiness component is unavailable.');
        }
    }
}
