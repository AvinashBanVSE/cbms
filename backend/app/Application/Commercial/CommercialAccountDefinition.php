<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Identifies a Commercial Account and the single Service Provider context
 * that owns its contracting and billing relationship.
 *
 * This contract does not infer ownership, user identity, purchaser, payer or
 * beneficiary from the account reference.
 */
final readonly class CommercialAccountDefinition
{
    public function __construct(
        public string $accountReference,
        public string $providerContextReference,
    ) {
        self::reference($accountReference, 'Commercial account');
        self::reference($providerContextReference, 'Commercial account provider context');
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
