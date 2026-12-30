<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Records a payment attempt request without contacting a payment provider. */
final readonly class CommercialPaymentAttemptDefinition
{
    public function __construct(
        public string $contextReference,
        public CanonicalIdentifier $invoice,
        public string $methodReference,
        public int $amountMinor,
        public string $currency,
        public string $idempotencyKey,
    ) {
        self::reference($contextReference, 'Commercial payment context');
        self::reference($methodReference, 'Commercial payment method');
        self::reference($idempotencyKey, 'Commercial payment idempotency key');
        if ($amountMinor < 1 || $currency !== 'INR') {
            throw new InvalidArgumentException('Commercial payment amount or currency is unavailable.');
        }
    }

    private static function reference(string $value, string $label): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
