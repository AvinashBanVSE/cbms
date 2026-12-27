<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;

/** Read-only reconciliation evidence for a still-valid protected staging plan. */
final readonly class InstallationStagingReconciliation
{
    public function __construct(
        public CanonicalIdentifier $target,
        public string $secretId,
        public int $generation,
        public string $inputFingerprint,
        public CarbonImmutable $reconciledAt,
    ) {}
}
