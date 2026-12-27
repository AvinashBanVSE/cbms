<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;

/** Read-only protected-console projection; it never exposes a deployment secret or verifier. */
final readonly class InstallationAttemptStatus
{
    public function __construct(
        public CanonicalIdentifier $target,
        public string $state,
        public int $generation,
        public ?string $secretState,
        public ?CarbonImmutable $expiresAt,
        public int $wrongAttempts,
        public ?CarbonImmutable $blockedUntil,
    ) {}
}
