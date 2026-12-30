<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Inventory of implemented Foundation record families; no retention policy is inferred. */
final class FoundationRecordPurposes
{
    /** Complete currently registered Foundation metadata without creating a retention policy. */
    public static function allRegistered(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([self::common(), self::security(), self::dataProtection(), self::business(), self::ownership(),
            self::authorization(), self::approval(), self::communication(), self::providerAndInstallation(), self::storage(),
            self::supplementalApplicationRecords()] as $family) {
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
            ['security.session_history', 4, 'session_security_history', 'immutable per-target administrative session outcomes', 'created', false],
            ['security.session_confirmation', 10, 'session_administration_confirmations', 'bounded exact administrative Session confirmation and proof binding', 'effective_end', true],
            ['security.retired_verifier', 10, 'retired_session_verifiers', 'protected replay prevention material', 'effective_end', true],
            ['security.session_identity', 8, 'account_session_identities', 'exact Account Context identity', 'business_lifetime', false],
            ['security.authenticator_history', 4, 'authenticator_history', 'immutable authenticator lifecycle', 'created', false],
        ] as [$code, $category, $table, $purpose, $anchor, $nonDisclosable]) {
            $registry->register(new RecordPurpose('foundation.'.$code, $category, 'Account and Security',
                'Foundation '.$table.' / Group 13 §§13.04–13.05', $purpose, 'sensitive', $nonDisclosable,
                ['main', 'organization'], $anchor, storage: 'PostgreSQL',
                access: 'exact Account or protected proof operation', acceptance: 'GF-04B metadata; GF-10A retention', tables: [$table]));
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
                access: 'exact governed Backend operation', acceptance: 'GF-04B metadata; GF-10A retention', tables: [$table]));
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
                storage: 'PostgreSQL', access: 'registered internal operation', acceptance: 'GF-11B', tables: [self::tableForCommon($code)]));
        }

        return $registry;
    }

    /** Current business identity and lifecycle records only. */
    public static function business(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['business.legal_identity', 1, 'business_legal_identities', 'registered legal identity', 'sensitive', 'business_lifetime', ['organization', 'unit']],
            ['business.professional_identity', 1, 'business_professional_identities', 'registered professional identity', 'sensitive', 'business_lifetime', ['organization', 'unit']],
            ['business.entity', 1, 'business_entities', 'current business entity identity and lifecycle state', 'sensitive', 'business_lifetime', ['organization', 'unit']],
            ['business.tenant_context', 6, 'tenant_contexts', 'exact Organization tenant context binding', 'sensitive', 'business_lifetime', ['organization']],
            ['business.lifecycle_history', 4, 'business_lifecycle_history', 'immutable business lifecycle and approval provenance', 'sensitive', 'created', ['organization', 'unit']],
        ] as [$code, $category, $table, $purpose, $classification, $anchor, $contexts]) {
            $registry->register(new RecordPurpose($code, $category, 'Business Identity', 'GF-01B '.$table.' / Group 13 §§13.01–13.05',
                $purpose, $classification, false, $contexts, $anchor, storage: 'PostgreSQL', access: 'exact business identity or lifecycle operation',
                acceptance: 'GF-01B and GF-11B', tables: [$table]));
        }

        return $registry;
    }

    /** Ownership, protected installation and exclusive Account bindings. */
    public static function ownership(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['ownership.owner', 1, 'owner_masters', 'current legal or natural Owner identity', 'sensitive', 'business_lifetime', ['main', 'provider', 'organization']],
            ['ownership.set', 1, 'ownership_sets', 'exact business Ownership set and version', 'sensitive', 'business_lifetime', ['main', 'provider', 'organization']],
            ['ownership.link', 1, 'ownership_links', 'current Owner membership', 'sensitive', 'business_lifetime', ['main', 'provider', 'organization']],
            ['ownership.history', 4, 'ownership_change_history', 'immutable Ownership change provenance', 'sensitive', 'created', ['main', 'provider', 'organization']],
            ['installation.control', 6, 'installation_controls', 'protected installation state and generation', 'sensitive', 'effective_end', ['main']],
            ['installation.portal_identity', 8, 'main_portal_identity', 'exclusive Main Portal account identity', 'sensitive', 'business_lifetime', ['main']],
            ['installation.portal_professional_identity', 8, 'main_portal_professional_identity', 'Main Portal professional identity', 'sensitive', 'business_lifetime', ['main']],
            ['installation.protected_root', 8, 'protected_root_identity', 'exclusive protected root identity', 'sensitive', 'business_lifetime', ['main']],
            ['account.main_binding', 8, 'main_account_bindings', 'exclusive Main Account binding', 'sensitive', 'business_lifetime', ['main']],
            ['account.provider_binding', 8, 'provider_account_bindings', 'exclusive Provider Account binding', 'sensitive', 'business_lifetime', ['provider']],
            ['account.customer_binding', 8, 'customer_account_bindings', 'exclusive customer Account binding', 'sensitive', 'business_lifetime', ['organization', 'unit']],
            ['account.reserved_username', 8, 'reserved_usernames', 'protected reserved Account name', 'sensitive', 'business_lifetime', ['main']],
            ['account.designation', 6, 'administrative_designations', 'current governed administrative designation', 'sensitive', 'effective_end', ['main', 'organization']],
            ['account.designation_history', 4, 'administrative_designation_history', 'immutable designation replacement history', 'sensitive', 'created', ['main', 'organization']],
            ['account.business_association', 8, 'user_business_associations', 'current exact User and business-unit association', 'sensitive', 'effective_end', ['organization', 'unit']],
        ] as [$code, $category, $table, $purpose, $classification, $anchor, $contexts]) {
            $registry->register(new RecordPurpose($code, $category, 'Ownership and Installation', 'GF-01A / Group 13 '.$table,
                $purpose, $classification, false, $contexts, $anchor, storage: 'PostgreSQL', access: 'exact Owner, installation or Account operation',
                acceptance: 'GF-01A and GF-11B', tables: [$table]));
        }

        return $registry;
    }

    /** Current authorization catalogues, versioned configurations and provenance. */
    public static function authorization(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['authorization.catalogue', 6, 'authorization_categories', 'governed category catalogue', 'effective_end'],
            ['authorization.resource', 6, 'authorization_resources', 'governed resource catalogue', 'effective_end'],
            ['authorization.action', 6, 'authorization_actions', 'governed action catalogue', 'effective_end'],
            ['authorization.permission', 6, 'authorization_permissions', 'governed permission composition', 'effective_end'],
            ['authorization.category_history', 4, 'authorization_category_history', 'immutable category change history', 'created'],
            ['authorization.template', 6, 'authorization_templates', 'Role template identity', 'effective_end'],
            ['authorization.template_version', 6, 'authorization_template_versions', 'versioned Role template', 'effective_end'],
            ['authorization.template_choice', 6, 'authorization_template_choices', 'template selector configuration', 'effective_end'],
            ['authorization.initial_profile', 6, 'authorization_initial_profiles', 'protected initial Role profile', 'effective_end'],
            ['authorization.role', 6, 'authorization_roles', 'governed Role identity', 'effective_end'],
            ['authorization.role_version', 6, 'authorization_role_versions', 'versioned Role permission and scope snapshot', 'effective_end'],
            ['authorization.assignment', 6, 'authorization_role_assignments', 'current exact Role assignment', 'effective_end'],
            ['authorization.scope', 6, 'authorization_scope_mappings', 'current exact Scope mapping', 'effective_end'],
            ['authorization.direct_grant', 6, 'authorization_direct_grants', 'current direct permission grant', 'effective_end'],
            ['authorization.restriction', 6, 'authorization_restrictions', 'current authority restriction', 'effective_end'],
            ['authorization.delegation_eligibility', 6, 'authorization_delegation_eligibility', 'versioned Delegation eligibility', 'effective_end'],
            ['authorization.delegation', 6, 'authorization_delegations', 'current bounded Delegation', 'effective_end'],
            ['authorization.delegation_ceiling', 6, 'authorization_delegation_ceilings', 'bounded delegation ceiling', 'effective_end'],
            ['authorization.restoration_block', 6, 'authorization_restoration_blocks', 'active Role or Scope restoration fence', 'effective_end'],
            ['authorization.history', 4, 'authorization_authority_history', 'immutable authority change provenance', 'created'],
        ] as [$code, $category, $table, $purpose, $anchor]) {
            $registry->register(new RecordPurpose($code, $category, 'Central Authorization', 'GF-02A '.$table.' / Group 13 §§13.01,13.04–13.05',
                $purpose, 'sensitive', false, ['main', 'provider', 'organization', 'unit'], $anchor, storage: 'PostgreSQL',
                access: 'exact centrally authorized Backend operation', acceptance: 'GF-02A and GF-11B', tables: [$table]));
        }

        return $registry;
    }

    /** Current Approval configuration, workflow evidence and Provider relationships. */
    public static function approval(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['approval.policy', 7, 'approval_policies', 'current governed Approval policy', 'effective_end'],
            ['approval.policy_revision', 6, 'approval_policy_revisions', 'immutable Approval policy revision', 'created'],
            ['approval.policy_condition', 7, 'approval_policy_conditions', 'typed Approval condition configuration', 'effective_end'],
            ['approval.policy_stage', 7, 'approval_policy_stages', 'versioned Approval workflow stage', 'effective_end'],
            ['approval.policy_history', 4, 'approval_policy_history', 'immutable Approval policy history', 'created'],
            ['approval.request', 7, 'approval_requests', 'Approval request and terminal outcome', 'completed'],
            ['approval.request_stage', 7, 'approval_request_stages', 'exact Approval request stage', 'completed'],
            ['approval.request_candidate', 7, 'approval_request_candidates', 'eligible Approval candidate evidence', 'completed'],
            ['approval.request_decision', 7, 'approval_request_decisions', 'immutable Approval decision evidence', 'created'],
            ['approval.request_event', 7, 'approval_request_events', 'immutable Approval workflow event', 'created'],
            ['approval.integrity_incident', 5, 'approval_integrity_incidents', 'Approval integrity incident evidence', 'created'],
            ['approval.terminal_event', 7, 'approval_request_terminal_events', 'immutable Approval terminal event', 'created'],
            ['approval.execution_evidence', 17, 'approval_execution_evidence', 'Approval controlled execution evidence', 'created'],
        ] as [$code, $category, $table, $purpose, $anchor]) {
            $registry->register(new RecordPurpose($code, $category, 'Approval Governance', 'GF-03A '.$table.' / Group 13 §§13.01,13.04–13.05',
                $purpose, 'sensitive', false, ['main', 'provider', 'organization', 'unit'], $anchor, storage: 'PostgreSQL',
                access: 'exact Approval governance or resolution operation', acceptance: 'GF-03A and GF-11B', tables: [$table]));
        }

        return $registry;
    }

    /** Provider context and protected/session configuration records. */
    public static function providerAndInstallation(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['provider.relationship', 6, 'service_provider_relationships', 'versioned exact service Provider relationship', 'effective_end', ['provider', 'organization']],
            ['installation.deployment_secret', 10, 'deployment_secrets', 'temporary protected installation proof', 'effective_end', ['main']],
            ['security.session_setting_revision', 6, 'session_setting_revisions', 'versioned Session security configuration', 'effective_end', ['main', 'provider', 'organization', 'unit']],
            ['security.policy_revision', 6, 'security_setting_revisions', 'versioned Authentication security configuration', 'effective_end', ['main', 'provider', 'organization', 'unit']],
        ] as [$code, $category, $table, $purpose, $anchor, $contexts]) {
            $registry->register(new RecordPurpose($code, $category, 'Provider and Security Configuration', 'GF-01B / Group 13 '.$table,
                $purpose, 'sensitive', $category === 10, $contexts, $anchor, storage: 'PostgreSQL', access: 'exact Provider or security operation',
                acceptance: 'GF-01B and GF-11B', tables: [$table]));
        }

        return $registry;
    }

    /** GF-06B provider-neutral storage metadata; no provider, locator or retention policy is inferred. */
    public static function storage(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['storage.object', 19, 'provider-neutral object identity, kind and version references', 'created', ['object_storage_objects', 'object_storage_versions']],
            ['storage.operation', 15, 'bounded storage operation, outcome and uncertainty evidence', 'completed', ['object_storage_versions', 'object_storage_operation_reconciliations']],
            ['storage.content_validation', 14, 'non-secret content type, size, filename and scanner evidence', 'created', ['object_storage_versions']],
        ] as [$code, $category, $purpose, $anchor, $tables]) {
            $registry->register(new RecordPurpose(
                $code,
                $category,
                'Object Storage',
                'GF-06B / Group 13 §13.07 rules 2–3, 11, 13, 16, 23–24',
                $purpose,
                'sensitive',
                false,
                ['main', 'provider', 'organization', 'unit'],
                $anchor,
                storage: 'provider-neutral metadata boundary',
                access: 'exact authorized storage operation',
                acceptance: 'GF-06B and GF-11B',
                tables: $tables,
            ));
        }

        return $registry;
    }

    /**
     * Application ledgers added after the original Foundation inventory.
     * These entries bind physical tables to source-derived metadata without
     * selecting a provider, retention policy or commercial interpretation.
     */
    private static function supplementalApplicationRecords(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['commercial', 'GF-07A–GF-07F', 'commercial_account_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_accounts'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_chargeback_execution_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_chargeback_executions'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_catalogue_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_catalogue_versions'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_catalogues'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_invoice_allocations_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_invoice_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_invoice_lines'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_invoices'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_ledger_accounts'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_ledger_entries'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_ledger_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_ledger_journals'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_ledger_period_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_ledger_periods'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_negative_balance_recoveries'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_order_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_orders'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payment_allocations'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payment_attempt_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payment_attempts'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payment_reconciliation_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payment_reconciliations'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payout_allocations'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payout_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_payouts'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_purchased_addon_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_purchased_addons'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_refund_execution_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_refund_executions'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_settlement_obligations'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_subscription_history'],
            ['commercial', 'GF-07A–GF-07F', 'commercial_subscriptions'],
            ['communication', 'GF-05A', 'communication_event_definition_history'],
            ['communication', 'GF-05A', 'communication_event_definitions'],
            ['communication', 'GF-05A', 'communication_event_occurrences'],
            ['communication', 'GF-05A', 'communication_notification_deliveries'],
            ['communication', 'GF-05A', 'communication_notification_delivery_attempt_history'],
            ['communication', 'GF-05A', 'communication_notification_delivery_attempts'],
            ['communication', 'GF-05A', 'communication_notification_delivery_evidence'],
            ['communication', 'GF-05A', 'communication_notification_delivery_history'],
            ['communication', 'GF-05A', 'communication_notification_digest_collection_history'],
            ['communication', 'GF-05A', 'communication_notification_digest_collections'],
            ['communication', 'GF-05A', 'communication_notification_digest_items'],
            ['communication', 'GF-05A', 'communication_notification_intent_history'],
            ['communication', 'GF-05A', 'communication_notification_intents'],
            ['communication', 'GF-05A', 'communication_notification_policies'],
            ['communication', 'GF-05A', 'communication_notification_policy_effective_version_history'],
            ['communication', 'GF-05A', 'communication_notification_policy_effective_versions'],
            ['communication', 'GF-05A', 'communication_notification_policy_history'],
            ['communication', 'GF-05A', 'communication_notification_policy_version_history'],
            ['communication', 'GF-05A', 'communication_notification_policy_versions'],
            ['communication', 'GF-05A', 'communication_notification_schedule_occurrence_history'],
            ['communication', 'GF-05A', 'communication_notification_schedule_occurrences'],
            ['installation', 'GF-05B', 'installation_otp_channels'],
            ['installation', 'GF-05B', 'installation_otp_issues'],
            ['installation', 'GF-05B', 'installation_owner_setups'],
            ['support', 'GF-06E', 'support_attachment_validation_evidence'],
            ['support', 'GF-06E', 'support_communication_mandate_history'],
            ['support', 'GF-06E', 'support_communication_mandates'],
            ['support', 'GF-06E', 'support_complaint_reviews'],
            ['support', 'GF-06E', 'support_diagnostic_disclosure_history'],
            ['support', 'GF-06E', 'support_diagnostic_disclosures'],
            ['support', 'GF-06E', 'support_escalation_history'],
            ['support', 'GF-06E', 'support_escalations'],
            ['support', 'GF-06E', 'support_internal_assistance_request_history'],
            ['support', 'GF-06E', 'support_internal_assistance_requests'],
            ['support', 'GF-06E', 'support_knowledge_article_history'],
            ['support', 'GF-06E', 'support_knowledge_articles'],
            ['support', 'GF-06E', 'support_major_incident_history'],
            ['support', 'GF-06E', 'support_major_incidents'],
            ['support', 'GF-06E', 'support_operational_ticket_link_history'],
            ['support', 'GF-06E', 'support_operational_ticket_links'],
            ['support', 'GF-06E', 'support_problem_history'],
            ['support', 'GF-06E', 'support_problems'],
            ['support', 'GF-06E', 'support_sla_policy_versions'],
            ['support', 'GF-06E', 'support_ticket_attachment_history'],
            ['support', 'GF-06E', 'support_ticket_attachments'],
            ['support', 'GF-06E', 'support_ticket_feedback'],
            ['support', 'GF-06E', 'support_ticket_feedback_history'],
            ['support', 'GF-06E', 'support_ticket_history'],
            ['support', 'GF-06E', 'support_ticket_messages'],
            ['support', 'GF-06E', 'support_ticket_participant_history'],
            ['support', 'GF-06E', 'support_ticket_participants'],
            ['support', 'GF-06E', 'support_ticket_responsibilities'],
            ['support', 'GF-06E', 'support_ticket_responsibility_history'],
            ['support', 'GF-06E', 'support_ticket_sla_measurements'],
            ['support', 'GF-06E', 'support_ticket_sla_warnings'],
            ['support', 'GF-06E', 'support_tickets'],
        ] as [$family, $sourcePackage, $table]) {
            $category = str_ends_with($table, '_history') ? 4 : 12;
            $registry->register(new RecordPurpose(
                'application.'.$family.'.'.$table,
                $category,
                'Application Ledger',
                $sourcePackage.' '.$table.' / Group 13 record-governance metadata',
                'authoritative application record metadata for '.$table,
                'sensitive',
                false,
                ['main', 'provider', 'organization', 'unit'],
                str_ends_with($table, '_history') ? 'created' : 'effective_end',
                storage: 'PostgreSQL',
                access: 'exact governed Backend operation',
                acceptance: $sourcePackage.' and GF-11B',
                tables: [$table],
            ));
        }

        return $registry;
    }

    /** GF-05A provider-neutral communication catalogue, contracts and configuration metadata. */
    public static function communication(): RecordPurposeRegistry
    {
        $registry = new RecordPurposeRegistry;
        foreach ([
            ['communication.required_recovery_intent', 12, 'required_recovery_communication_intents', 'required security communication intent bound to committed administrative recovery, approved message purpose and affected Account', 'created'],
            ['communication.recovery_notice_delivery_outcome', 12, 'recovery_notice_delivery_outcomes', 'append-only not-dispatched outcome bound to the exact required Recovery Notice intent, Account, mandatory audit and durable outbox', 'created'],
            ['communication.message', 12, 'communication_messages', 'immutable rendered Message contract snapshot bound to one exact required Recovery Notice intent', 'created'],
            ['communication.recovery_notice_delivery', 12, 'recovery_notice_deliveries', 'one logical Email Delivery per exact required Recovery Notice intent, initially Pending and suppressible only with its committed durable non-dispatch outcome', 'created'],
            ['communication.recovery_notice_delivery_history', 4, 'recovery_notice_delivery_history', 'append-only exact state history for the logical required Recovery Notice Delivery', 'created'],
            ['communication.recovery_notice_delivery_attempt', 12, 'recovery_notice_delivery_attempts', 'durable exact-route Recovery Notice Attempt bound to the logical Delivery, verified recipient fingerprint and credential generation', 'created'],
            ['communication.recovery_notice_delivery_attempt_history', 4, 'recovery_notice_delivery_attempt_history', 'append-only provider submission and uncertainty evidence history for one exact Recovery Notice Attempt', 'created'],
            ['communication.channel_catalogue', 6, 'communication_channel_catalogues', 'current provider-neutral channel identity and metadata', 'effective_end'],
            ['communication.channel_catalogue_history', 4, 'communication_channel_catalogue_history', 'immutable channel catalogue change provenance', 'created'],
            ['communication.channel_contract_version', 6, 'communication_channel_contract_versions', 'current provider-neutral channel contract draft', 'effective_end'],
            ['communication.channel_contract_history', 4, 'communication_channel_contract_history', 'immutable channel contract change provenance', 'created'],
            ['communication.channel_effective_contract', 6, 'communication_channel_effective_contracts', 'current effective provider-neutral channel contract selection', 'effective_end'],
            ['communication.channel_effective_contract_history', 4, 'communication_channel_effective_contract_history', 'immutable channel contract selection provenance', 'created'],
            ['communication.provider_configuration', 6, 'communication_provider_configurations', 'current non-serving provider configuration metadata', 'created'],
            ['communication.provider_configuration_history', 4, 'communication_provider_configuration_history', 'immutable provider configuration change provenance', 'created'],
            ['communication.message_template', 6, 'communication_message_templates', 'current provider-neutral Logical Message Template metadata and applicability', 'effective_end'],
            ['communication.message_template_history', 4, 'communication_message_template_history', 'immutable Logical Message Template lifecycle and metadata provenance', 'created'],
            ['communication.message_template_variant', 6, 'communication_message_template_variants', 'stable provider-neutral channel/language/context variant identity', 'created'],
            ['communication.message_template_variant_version', 6, 'communication_message_template_variant_versions', 'Draft message content bound to one registered development contract', 'effective_end'],
            ['communication.message_template_variant_history', 4, 'communication_message_template_variant_history', 'immutable variant-version draft and terminal-state provenance', 'created'],
            ['communication.message_template_effective_version', 6, 'communication_message_template_effective_versions', 'current effective Published message template version per stable variant', 'effective_end'],
            ['communication.message_template_effective_version_history', 4, 'communication_message_template_effective_version_history', 'immutable message template effective-version selection provenance', 'created'],
            ['communication.channel_qualification_evidence', 4, 'communication_channel_qualification_evidence', 'independent version and generation bound provider qualification evidence', 'created'],
            ['communication.provider_configuration_qualification', 4, 'communication_provider_configuration_qualification_evidence', 'independent exact provider configuration version and external rights qualification evidence', 'created'],
        ] as [$code, $category, $table, $purpose, $anchor]) {
            if ($code === 'communication.required_recovery_intent') {
                $source = 'GF-05A '.$table.' / Group 12 §10.3';
            } elseif (in_array($code, ['communication.channel_qualification_evidence', 'communication.provider_configuration_qualification'], true)) {
                $source = 'GF-05A '.$table.' / Group 12 CPR.R014';
            } elseif (str_starts_with($code, 'communication.message_template_effective_version')) {
                $source = 'GF-05A '.$table.' / Group 12 §9.4, G12.V004–V013';
            } else {
                $source = 'GF-05A '.$table.' / Group 12 §§8, 16.7';
            }
            $registry->register(new RecordPurpose($code, $category, 'Communication',
                $source, $purpose, 'sensitive', false,
                $code === 'communication.required_recovery_intent' ? ['main', 'organization'] : ['main'], $anchor,
                storage: 'PostgreSQL', access: 'exact governed communication operation',
                acceptance: 'GF-05A and GF-11B', tables: [$table]));
        }

        return $registry;
    }

    private static function tableForCommon(string $code): string
    {
        return match ($code) {
            'execution.attempt' => 'execution_attempts',
            'execution.audit' => 'mandatory_audit',
            'execution.outbox' => 'durable_outbox',
            'capacity.pool' => 'capacity_pools',
            'capacity.allocation' => 'capacity_allocations',
            default => throw new \InvalidArgumentException('Unknown common record purpose.'),
        };
    }
}
