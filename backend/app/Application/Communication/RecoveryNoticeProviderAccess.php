<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Trusted installation-specific provider bindings. There is deliberately no
 * default sender, fallback credential or request-based implementation.
 */
interface RecoveryNoticeProviderAccess
{
    /**
     * Require current qualified endpoint, sender, purpose and disclosure.
     * Read the approved subject and sender under the admission transaction.
     *
     * @return array{connection:ProviderEmailConnection,address:string,name:string,subject:string}
     */
    public function sender(ProviderRouteSelectionCandidate $route): array;

    /**
     * Require separately authorized, read-only log access for the original
     * provider account and region, even when sending is no longer permitted.
     *
     * @return array{connection:ProviderEmailEvidenceConnection,credential:ProviderEmailEvidenceCredential}
     */
    public function evidence(CanonicalIdentifier $attempt, string $connectionId, int $version): array;
}
