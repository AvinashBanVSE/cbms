<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Trusted runtime boundary for resolving one notification Attempt's exact
 * provider-evidence inquiry. It has no request or fallback implementation.
 */
interface NotificationProviderEmailEvidenceAccess
{
    /**
     * @return array{recipient_reference:string,inquiry:ProviderEmailEvidenceInquiry,connection:ProviderEmailEvidenceConnection,credential:ProviderEmailEvidenceCredential}
     */
    public function evidence(
        CanonicalIdentifier $attempt,
        string $recipientReference,
        string $connectionId,
        int $connectionVersion,
    ): array;
}
