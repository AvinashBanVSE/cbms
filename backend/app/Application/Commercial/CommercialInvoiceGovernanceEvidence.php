<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/** Secret-free reference to an approved invoice governance or recovery basis. */
final readonly class CommercialInvoiceGovernanceEvidence
{
    public function __construct(public string $reference)
    {
        if ($reference === '' || trim($reference) !== $reference || mb_strlen($reference) > 150
            || preg_match('/[\r\n\x00]/', $reference) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $reference) !== 1) {
            throw new InvalidArgumentException('Commercial invoice governance evidence is unavailable.');
        }
    }
}
