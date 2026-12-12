<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Actual GF-01C common tables only; later business owners register their own exact types. */
final class FoundationRecordPurposes
{
    /** Complete currently registered Foundation metadata without creating a retention policy. */
    public static function allRegistered(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([self::common(), self::security(), self::dataProtection()] as $family) {
            foreach ($family->all() as $purpose) {
                $registry->register($purpose);
            }
        }

        return $registry;
    }

    /** Current Account, authentication and Session records; validity is separate from retention. */
    public static function security(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['account.identity', 8, 'user_masters', 'exclusive User identity and lifecycle', 'business_lifetime', false],
            ['account.history', 4, 'user_account_history', 'immutable Account lifecycle', 'created', false],
            ['account.association_history', 4, 'user_business_association_history', 'immutable exact unit association and Scope loss', 'created', false],
            ['security.credential', 9, 'credential_identities', 'current password identity and generation', 'effective_end', false],
            ['security.password_history', 4, 'password_history', 'credential reuse prevention evidence', 'created', false],
            ['security.otp_channel', 9, 'otp_channels', 'rate and channel state', 'effective_end', false],
            ['security.otp_issue', 10, 'otp_issues', 'temporary protected proof', 'effective_end', true],
            ['security.restricted_flow', 10, 'restricted_security_flows', 'temporary restricted proof protocol', 'effective_end', true],
            ['security.totp_authenticator', 9, 'totp_authenticators', 'current protected authenticator', 'effective_end', false],
            ['security.totp_challenge', 9, 'totp_challenge_state', 'account-wide attempt evidence', 'effective_end', false],
            ['security.session', 9, 'normal_sessions', 'bounded active and ended Session', 'effective_end', false],
            ['security.retired_verifier', 10, 'retired_session_verifiers', 'protected replay prevention material', 'effective_end', true],
            ['security.session_identity', 8, 'account_session_identities', 'exact Account Context identity', 'business_lifetime', false],
            ['security.authenticator_history', 4, 'authenticator_history', 'immutable authenticator lifecycle', 'created', false],
        ] as [$code, $category, $table, $purpose, $anchor, $nonDisclosable]) {
            $registry->register(new RecordPurpose('foundation.'.$code, $category, 'Account and Security',
                'Foundation '.$table.' / Group 13 §§13.04–13.05', $purpose, 'sensitive', $nonDisclosable,
                ['main', 'organization'], $anchor, storage: 'PostgreSQL',
                access: 'exact Account or protected proof operation', acceptance: 'GF-04B metadata; GF-10A retention'));
        }

        return $registry;
    }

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
