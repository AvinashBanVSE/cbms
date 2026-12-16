<?php

declare(strict_types=1);

namespace App\Application\Approval;

/** Only local operations with an obligatory, atomic domain effect can prove its absence. */
interface AtomicNoncommitProbe
{
    public function provesNoncommit(string $attemptId): bool;
}
