<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Provider-neutral, secret-free evidence for a terminal payment attempt
 * outcome. It is supplied by an authorized evidence adapter, never by a
 * browser success flag.
 */
final readonly class CommercialPaymentOutcomeEvidence
{
    public function __construct(
        public CommercialPaymentAttemptState $outcome,
        public string $providerReference,
        public int $amountMinor,
        public string $currency,
        public string $evidenceReference,
    ) {
        if (! in_array($outcome, [CommercialPaymentAttemptState::Successful, CommercialPaymentAttemptState::Failed], true)
            || $amountMinor < 1 || $currency !== 'INR') {
            throw new InvalidArgumentException('Commercial payment outcome evidence is unavailable.');
        }
        foreach ([$providerReference, $evidenceReference] as $reference) {
            if ($reference === '' || trim($reference) !== $reference || mb_strlen($reference) > 150
                || preg_match('/[\r\n\x00]/', $reference) === 1
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $reference) !== 1) {
                throw new InvalidArgumentException('Commercial payment outcome evidence is unavailable.');
            }
        }
    }
}
