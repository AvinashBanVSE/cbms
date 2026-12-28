<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;

/** Non-serving evidence that one exact protected installation may enter its atomic writer. */
final readonly class InstallationFinalizationAdmission
{
    public function __construct(
        public CanonicalIdentifier $target,
        public string $secretId,
        public int $generation,
        public string $inputFingerprint,
        public string $confirmationFingerprint,
        public CarbonImmutable $admittedAt,
    ) {}
}
