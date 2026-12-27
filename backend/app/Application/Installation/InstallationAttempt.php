<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use SensitiveParameter;

/** One protected installation attempt; the raw deployment secret is returned only at issuance. */
final readonly class InstallationAttempt
{
    public function __construct(
        public CanonicalIdentifier $target,
        public string $secretId,
        public int $generation,
        #[SensitiveParameter] public string $secret,
        public CarbonImmutable $expiresAt,
    ) {}
}
