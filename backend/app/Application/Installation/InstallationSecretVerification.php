<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** Non-secret proof reference consumed by the later atomic installation finalizer. */
final readonly class InstallationSecretVerification
{
    public function __construct(
        public CanonicalIdentifier $target,
        public string $secretId,
        public int $generation,
        public string $operatorReference,
    ) {}
}
