<?php

declare(strict_types=1);

namespace App\Application\Installation;

enum InstallationReadinessEvidenceState: string
{
    case Verified = 'verified';
    case Unavailable = 'unavailable';
    case Stale = 'stale';
    case Conflicting = 'conflicting';
}
