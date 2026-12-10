<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Actual GF-01C common tables only; later business owners register their own exact types. */
final class FoundationRecordPurposes
{
    public static function common(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        $contexts = ['main', 'provider', 'organization', 'unit'];
        foreach ([
            ['execution.attempt', 15, 'Execution', 'idempotent operation and uncertainty', 'sensitive', 'created'],
            ['execution.audit', 5, 'Audit', 'independent accountability', 'sensitive', 'created'],
            ['execution.outbox', 11, 'Communication', 'registered event delivery and receipt', 'sensitive', 'completed'],
            ['capacity.pool', 6, 'Commercial', 'versioned capacity definition', 'sensitive', 'effective_end'],
            ['capacity.allocation', 12, 'Commercial', 'reservation and consumption evidence', 'sensitive', 'completed'],
        ] as [$code, $category, $owner, $purpose, $classification, $anchor]) {
            $registry->register(new RecordPurpose($code, $category, $owner, 'GF-01C common schema / Group 13 §13.01',
                $purpose, $classification, false, $contexts, $anchor,
                storage: 'PostgreSQL', access: 'registered internal operation', acceptance: 'GF-11B'));
        }

        return $registry;
    }
}
