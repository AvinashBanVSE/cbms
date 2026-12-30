<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/** Binds completion to the exact accepted order terms and executed operation. */
final readonly class CommercialOrderExecutionEvidence
{
    public function __construct(
        public string $operationReference,
        public string $termsFingerprint,
        public string $resultReference,
    ) {
        foreach ([$operationReference, $resultReference] as $reference) {
            if ($reference === '' || trim($reference) !== $reference || mb_strlen($reference) > 150
                || preg_match('/[\r\n\x00]/', $reference) === 1
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $reference) !== 1) {
                throw new InvalidArgumentException('Commercial order execution evidence is unavailable.');
            }
        }
        if (preg_match('/^[a-f0-9]{64}$/D', $termsFingerprint) !== 1) {
            throw new InvalidArgumentException('Commercial order terms fingerprint is unavailable.');
        }
    }
}
