<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Generic notification evidence remains non-serving until trusted access is qualified. */
final class FailClosedNotificationProviderEmailEvidenceAccess implements NotificationProviderEmailEvidenceAccess
{
    public function evidence(
        CanonicalIdentifier $attempt,
        string $recipientReference,
        string $connectionId,
        int $connectionVersion,
    ): array {
        throw new InvalidArgumentException('Notification provider evidence route unavailable.');
    }
}
