<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/**
 * Immutable, policy-selected recovery instruction linked to a posted journal.
 * It records the approved recovery mode; it does not execute a bank debit or
 * invent the ledger accounts needed for a later policy-specific posting.
 */
final readonly class CommercialNegativeBalanceRecoveryDefinition
{
    public function __construct(
        public string $contextReference,
        public string $recoveryReference,
        public CanonicalIdentifier $sourceJournal,
        public string $accountReference,
        public int $amountMinor,
        public string $currency,
        public CommercialNegativeBalanceRecoveryMode $mode,
    ) {
        self::reference($contextReference, 'Commercial recovery context');
        self::reference($recoveryReference, 'Commercial recovery reference');
        self::reference($accountReference, 'Commercial recovery account');
        if ($amountMinor < 1 || $currency !== 'INR') {
            throw new InvalidArgumentException('Commercial recovery amount or currency is unavailable.');
        }
    }

    /** @return array{context_reference:string,recovery_reference:string,source_journal_id:string,account_reference:string,amount_minor:int,currency:string,mode:string} */
    public function toArray(): array
    {
        return [
            'context_reference' => $this->contextReference,
            'recovery_reference' => $this->recoveryReference,
            'source_journal_id' => $this->sourceJournal->value,
            'account_reference' => $this->accountReference,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'mode' => $this->mode->value,
        ];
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
