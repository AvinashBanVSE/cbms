<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Actual GF-01C common tables only; later business owners register their own exact types. */
final class FoundationRecordPurposes
{
    /** GF-04B protected governing records; no unqualified retention or disposal policy is inferred. */
    public static function dataProtection(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['clearance.grant', 6, 'sensitive_clearance_grants', 'current bounded positive grant', 'effective_end'],
            ['clearance.history', 4, 'sensitive_clearance_history', 'immutable grant lifecycle and provenance', 'created'],
            ['clearance.role_review', 17, 'sensitive_clearance_role_reviews', 'exact Role restoration evidence', 'created'],
            ['clearance.management_ceiling', 6, 'clearance_management_ceilings', 'versioned management ceiling', 'effective_end'],
            ['clearance.delegation_ceiling', 6, 'clearance_delegation_ceilings', 'bounded delegation ceiling', 'effective_end'],
            ['clearance.ceiling_withdrawal', 4, 'clearance_ceiling_withdrawals', 'immutable withdrawal provenance', 'created'],
            ['clearance.account_review', 17, 'clearance_account_restoration_reviews', 'exact Account restoration evidence', 'created'],
            ['clearance.scope_loss', 4, 'clearance_scope_losses', 'observed Scope loss evidence', 'created'],
            ['clearance.scope_review', 17, 'clearance_scope_restoration_reviews', 'exact Scope restoration evidence', 'created'],
            ['clearance.association_review', 17, 'clearance_association_restoration_reviews', 'exact association restoration evidence', 'created'],
            ['classification.configuration', 6, 'organization_data_classifications', 'current Organization strengthening', 'effective_end'],
            ['classification.history', 4, 'organization_data_classification_history', 'immutable strengthening provenance', 'created'],
        ] as [$code, $category, $table, $purpose, $anchor]) {
            $registry->register(new RecordPurpose('data_protection.'.$code, $category, 'Data Protection',
                'GF-04B '.$table.' / Group 13 §§13.04–13.05', $purpose, 'sensitive', false,
                ['main', 'organization'], $anchor, storage: 'PostgreSQL',
                access: 'exact governed Backend operation', acceptance: 'GF-04B metadata; GF-10A retention'));
        }

        return $registry;
    }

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
