<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/** Diagnostic metadata only: no actor, tenant, request, payload, receipt or exception text. */
final class ExecutionObservation
{
    public function record(string $phase, string $attempt): void
    {
        if (! in_array($phase, ['committed', 'uncertain', 'aborted', 'claimed', 'delivered'], true)) {
            throw new InvalidArgumentException('Unknown observation phase.');
        }
        CanonicalIdentifier::fromString($attempt);
        Log::info('execution.transition', ['phase' => $phase, 'attempt' => $attempt]);
    }
}
