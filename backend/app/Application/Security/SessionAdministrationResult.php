<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Actual per-target outcome; no aggregate success is inferred from a partial result. */
final readonly class SessionAdministrationResult
{
    /**
     * @param  list<array{session: CanonicalIdentifier, outcome: string, expectedGeneration: int, actualGeneration: int}>  $outcomes
     */
    public function __construct(public CanonicalIdentifier $attempt, public array $outcomes) {}
}
