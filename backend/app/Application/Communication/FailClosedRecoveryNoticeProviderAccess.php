<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Provider route access remains non-serving until qualified runtime bindings exist. */
final class FailClosedRecoveryNoticeProviderAccess implements RecoveryNoticeProviderAccess
{
    public function sender(ProviderRouteSelectionCandidate $route): RecoveryNoticeProviderSender
    {
        throw new InvalidArgumentException('Recovery Notice provider route unavailable.');
    }

    public function evidence(CanonicalIdentifier $attempt, string $connectionId, int $version): array
    {
        throw new InvalidArgumentException('Recovery Notice provider evidence route unavailable.');
    }
}
