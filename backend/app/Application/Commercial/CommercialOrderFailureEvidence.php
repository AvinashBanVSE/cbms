<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/** Decisive, secret-free evidence that an order mutation did not complete. */
final readonly class CommercialOrderFailureEvidence
{
    public function __construct(public string $failureReference)
    {
        if ($failureReference === '' || trim($failureReference) !== $failureReference || mb_strlen($failureReference) > 150
            || preg_match('/[\r\n\x00]/', $failureReference) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $failureReference) !== 1) {
            throw new InvalidArgumentException('Commercial order failure evidence is unavailable.');
        }
    }
}
