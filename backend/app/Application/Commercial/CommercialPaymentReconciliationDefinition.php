<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Identifies one immutable invoice/payment reconciliation attempt. */
final readonly class CommercialPaymentReconciliationDefinition
{
    public function __construct(
        public string $contextReference,
        public CanonicalIdentifier $invoice,
        public string $reconciliationReference,
    ) {
        foreach ([$contextReference, $reconciliationReference] as $reference) {
            if ($reference === '' || trim($reference) !== $reference || mb_strlen($reference) > 150
                || preg_match('/[\r\n\x00]/', $reference) === 1
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $reference) !== 1) {
                throw new InvalidArgumentException('Commercial reconciliation reference is unavailable.');
            }
        }
    }
}
