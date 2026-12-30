<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** A new balanced correction journal linked to an immutable posted journal. */
final readonly class CommercialLedgerCorrectionDefinition
{
    public function __construct(
        public CanonicalIdentifier $originalJournal,
        public CommercialLedgerPostingDefinition $posting,
        public string $journalKind,
    ) {
        if (! in_array($journalKind, ['reversal', 'adjustment'], true)) {
            throw new InvalidArgumentException('Commercial ledger correction kind is unavailable.');
        }
    }

    /** @return array{journal_kind:string,linked_journal_id:string,posting:array<string,mixed>} */
    public function toArray(): array
    {
        return [
            'journal_kind' => $this->journalKind,
            'linked_journal_id' => $this->originalJournal->value,
            'posting' => $this->posting->toArray(),
        ];
    }
}
