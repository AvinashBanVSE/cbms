<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** Non-secret result of one committed protected installation transaction. */
final readonly class ProtectedInstallationCommitResult
{
    public function __construct(
        public CanonicalIdentifier $target,
        public CanonicalIdentifier $portal,
        public CanonicalIdentifier $account,
        public string $userCode,
        public CanonicalIdentifier $protectedRole,
        public CanonicalIdentifier $protectedAssignment,
        public int $generation,
    ) {}
}
