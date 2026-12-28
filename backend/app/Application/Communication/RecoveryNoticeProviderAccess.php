<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Trusted installation/runtime boundary for provider route and evidence access.
 * It deliberately has no default sender, fallback credential or request input.
 */
interface RecoveryNoticeProviderAccess
{
    public function sender(ProviderRouteSelectionCandidate $route): RecoveryNoticeProviderSender;

    /**
     * @return array{connection:ProviderEmailEvidenceConnection,credential:ProviderEmailEvidenceCredential}
     */
    public function evidence(CanonicalIdentifier $attempt, string $connectionId, int $version): array;
}
