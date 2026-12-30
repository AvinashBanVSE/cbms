<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/** Secret-free terminal evidence for a chargeback attempt. */
final readonly class CommercialChargebackExecutionOutcomeEvidence
{
    public function __construct(
        public CommercialChargebackExecutionState $outcome,
        public string $providerReference,
        public int $amountMinor,
        public string $currency,
        public string $evidenceReference,
    ) {
        if (! in_array($outcome, [CommercialChargebackExecutionState::Successful,
            CommercialChargebackExecutionState::Failed], true) || $amountMinor < 1 || $currency !== 'INR') {
            throw new InvalidArgumentException('Commercial chargeback outcome evidence is unavailable.');
        }
        foreach ([$providerReference, $evidenceReference] as $reference) {
            if ($reference === '' || trim($reference) !== $reference || mb_strlen($reference) > 150
                || preg_match('/[\r\n\x00]/', $reference) === 1
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $reference) !== 1) {
                throw new InvalidArgumentException('Commercial chargeback outcome evidence is unavailable.');
            }
        }
    }
}
