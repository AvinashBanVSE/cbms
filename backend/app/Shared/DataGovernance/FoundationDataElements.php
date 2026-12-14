<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Explicit field-by-field inventory for protected authentication and session resources. */
final class FoundationDataElements
{
    /** @var array<string, string> Stable semantic IDs retained across technical field/resource renames. */
    private const IDENTITIES = [
        'user_masters.id' => 'foundation.user-masters.id',
        'user_masters.user_code' => 'foundation.user-masters.user-code',
        'user_masters.email' => 'foundation.user-masters.email',
        'user_masters.email_verified' => 'foundation.user-masters.email-verified',
        'user_masters.email_login_enabled' => 'foundation.user-masters.email-login-enabled',
        'user_masters.username' => 'foundation.user-masters.username',
        'user_masters.username_login_enabled' => 'foundation.user-masters.username-login-enabled',
        'user_masters.mobile' => 'foundation.user-masters.mobile',
        'user_masters.mobile_verified' => 'foundation.user-masters.mobile-verified',
        'user_masters.mobile_login_enabled' => 'foundation.user-masters.mobile-login-enabled',
        'user_masters.state' => 'foundation.user-masters.state',
        'user_masters.version' => 'foundation.user-masters.version',
        'user_masters.lifecycle_operation_id' => 'foundation.user-masters.lifecycle-operation-id',
        'user_masters.lifecycle_actor' => 'foundation.user-masters.lifecycle-actor',
        'user_masters.lifecycle_reason' => 'foundation.user-masters.lifecycle-reason',
        'user_masters.lifecycle_at' => 'foundation.user-masters.lifecycle-at',
        'user_masters.created_at' => 'foundation.user-masters.created-at',
        'user_masters.updated_at' => 'foundation.user-masters.updated-at',
        'user_account_history.operation_id' => 'foundation.user-account-history.operation-id',
        'user_account_history.user_id' => 'foundation.user-account-history.user-id',
        'user_account_history.prior_state' => 'foundation.user-account-history.prior-state',
        'user_account_history.next_state' => 'foundation.user-account-history.next-state',
        'user_account_history.version' => 'foundation.user-account-history.version',
        'user_account_history.actor_reference' => 'foundation.user-account-history.actor-reference',
        'user_account_history.reason' => 'foundation.user-account-history.reason',
        'user_account_history.effective_at' => 'foundation.user-account-history.effective-at',
        'user_account_history.recorded_at' => 'foundation.user-account-history.recorded-at',
        'credential_identities.user_id' => 'foundation.credential-identities.user-id',
        'credential_identities.password_hash' => 'foundation.credential-identities.password-hash',
        'credential_identities.established_at' => 'foundation.credential-identities.established-at',
        'credential_identities.generation' => 'foundation.credential-identities.generation',
        'credential_identities.mfa_reenrollment_required' => 'foundation.credential-identities.mfa-reenrollment-required',
        'credential_identities.user_activation_generation' => 'foundation.credential-identities.user-activation-generation',
        'password_history.id' => 'foundation.password-history.id',
        'password_history.user_id' => 'foundation.password-history.user-id',
        'password_history.hash' => 'foundation.password-history.hash',
        'password_history.created_at' => 'foundation.password-history.created-at',
        'otp_channels.user_id' => 'foundation.otp-channels.user-id',
        'otp_channels.purpose' => 'foundation.otp-channels.purpose',
        'otp_channels.resends' => 'foundation.otp-channels.resends',
        'otp_channels.last_issued_at' => 'foundation.otp-channels.last-issued-at',
        'otp_channels.blocked_until' => 'foundation.otp-channels.blocked-until',
        'otp_issues.id' => 'foundation.otp-issues.id',
        'otp_issues.user_id' => 'foundation.otp-issues.user-id',
        'otp_issues.purpose' => 'foundation.otp-issues.purpose',
        'otp_issues.verifier' => 'foundation.otp-issues.verifier',
        'otp_issues.wrong_attempts' => 'foundation.otp-issues.wrong-attempts',
        'otp_issues.expires_at' => 'foundation.otp-issues.expires-at',
        'otp_issues.consumed_at' => 'foundation.otp-issues.consumed-at',
        'otp_issues.created_at' => 'foundation.otp-issues.created-at',
        'restricted_security_flows.id' => 'foundation.restricted-security-flows.id',
        'restricted_security_flows.user_id' => 'foundation.restricted-security-flows.user-id',
        'restricted_security_flows.purpose' => 'foundation.restricted-security-flows.purpose',
        'restricted_security_flows.context_kind' => 'foundation.restricted-security-flows.context-kind',
        'restricted_security_flows.business_id' => 'foundation.restricted-security-flows.business-id',
        'restricted_security_flows.secret_verifier' => 'foundation.restricted-security-flows.secret-verifier',
        'restricted_security_flows.mode' => 'foundation.restricted-security-flows.mode',
        'restricted_security_flows.otp_verified' => 'foundation.restricted-security-flows.otp-verified',
        'restricted_security_flows.temporary_verified' => 'foundation.restricted-security-flows.temporary-verified',
        'restricted_security_flows.temporary_verifier' => 'foundation.restricted-security-flows.temporary-verifier',
        'restricted_security_flows.credential_generation' => 'foundation.restricted-security-flows.credential-generation',
        'restricted_security_flows.failures' => 'foundation.restricted-security-flows.failures',
        'restricted_security_flows.expires_at' => 'foundation.restricted-security-flows.expires-at',
        'restricted_security_flows.ended_at' => 'foundation.restricted-security-flows.ended-at',
        'restricted_security_flows.created_at' => 'foundation.restricted-security-flows.created-at',
        'restricted_security_flows.admission_identity_id' => 'foundation.restricted-security-flows.admission-identity-id',
        'restricted_security_flows.admission_binding' => 'foundation.restricted-security-flows.admission-binding',
        'restricted_security_flows.admission_mfa' => 'foundation.restricted-security-flows.admission-mfa',
        'restricted_security_flows.recovery_mfa_verified' => 'foundation.restricted-security-flows.recovery-mfa-verified',
        'restricted_security_flows.recovery_password_completed' => 'foundation.restricted-security-flows.recovery-password-completed',
        'restricted_security_flows.recovery_channel' => 'foundation.restricted-security-flows.recovery-channel',
        'restricted_security_flows.recovery_destination_verifier' => 'foundation.restricted-security-flows.recovery-destination-verifier',
        'restricted_security_flows.temporary_expires_at' => 'foundation.restricted-security-flows.temporary-expires-at',
        'restricted_security_flows.setup_policy' => 'foundation.restricted-security-flows.setup-policy',
        'totp_authenticators.user_id' => 'foundation.totp-authenticators.user-id',
        'totp_authenticators.encrypted_secret' => 'foundation.totp-authenticators.encrypted-secret',
        'totp_authenticators.last_step' => 'foundation.totp-authenticators.last-step',
        'totp_authenticators.enrolled_at' => 'foundation.totp-authenticators.enrolled-at',
        'totp_challenge_state.user_id' => 'foundation.totp-challenge-state.user-id',
        'totp_challenge_state.failed_attempts' => 'foundation.totp-challenge-state.failed-attempts',
        'totp_challenge_state.window_started_at' => 'foundation.totp-challenge-state.window-started-at',
        'totp_challenge_state.blocked_until' => 'foundation.totp-challenge-state.blocked-until',
        'totp_challenge_state.last_success_at' => 'foundation.totp-challenge-state.last-success-at',
        'normal_sessions.id' => 'foundation.normal-sessions.id',
        'normal_sessions.identity_id' => 'foundation.normal-sessions.identity-id',
        'normal_sessions.client' => 'foundation.normal-sessions.client',
        'normal_sessions.instance_key' => 'foundation.normal-sessions.instance-key',
        'normal_sessions.host_key' => 'foundation.normal-sessions.host-key',
        'normal_sessions.host_generation' => 'foundation.normal-sessions.host-generation',
        'normal_sessions.secret_verifier' => 'foundation.normal-sessions.secret-verifier',
        'normal_sessions.generation' => 'foundation.normal-sessions.generation',
        'normal_sessions.credential_generation' => 'foundation.normal-sessions.credential-generation',
        'normal_sessions.instance_generation' => 'foundation.normal-sessions.instance-generation',
        'normal_sessions.mfa_proved' => 'foundation.normal-sessions.mfa-proved',
        'normal_sessions.state' => 'foundation.normal-sessions.state',
        'normal_sessions.authenticated_at' => 'foundation.normal-sessions.authenticated-at',
        'normal_sessions.last_activity_at' => 'foundation.normal-sessions.last-activity-at',
        'normal_sessions.idle_deadline' => 'foundation.normal-sessions.idle-deadline',
        'normal_sessions.absolute_deadline' => 'foundation.normal-sessions.absolute-deadline',
        'normal_sessions.policy_absolute_deadline' => 'foundation.normal-sessions.policy-absolute-deadline',
        'normal_sessions.ended_at' => 'foundation.normal-sessions.ended-at',
        'normal_sessions.end_reason' => 'foundation.normal-sessions.end-reason',
        'retired_session_verifiers.session_id' => 'foundation.retired-session-verifiers.session-id',
        'retired_session_verifiers.verifier' => 'foundation.retired-session-verifiers.verifier',
        'retired_session_verifiers.retired_at' => 'foundation.retired-session-verifiers.retired-at',
        'account_session_identities.id' => 'foundation.account-session-identities.id',
        'account_session_identities.user_id' => 'foundation.account-session-identities.user-id',
        'account_session_identities.context_kind' => 'foundation.account-session-identities.context-kind',
        'account_session_identities.business_id' => 'foundation.account-session-identities.business-id',
        'account_session_identities.created_at' => 'foundation.account-session-identities.created-at',
        'authenticator_history.flow_id' => 'foundation.authenticator-history.flow-id',
        'authenticator_history.event' => 'foundation.authenticator-history.event',
        'authenticator_history.recorded_at' => 'foundation.authenticator-history.recorded-at',
        'session_security_history.id' => 'foundation.session-security-history.id',
        'session_security_history.attempt_id' => 'foundation.session-security-history.attempt-id',
        'session_security_history.attempt_owner' => 'foundation.session-security-history.attempt-owner',
        'session_security_history.account_id' => 'foundation.session-security-history.account-id',
        'session_security_history.attempt_context' => 'foundation.session-security-history.attempt-context',
        'session_security_history.session_id' => 'foundation.session-security-history.session-id',
        'session_security_history.identity_id' => 'foundation.session-security-history.identity-id',
        'session_security_history.operation' => 'foundation.session-security-history.operation',
        'session_security_history.outcome' => 'foundation.session-security-history.outcome',
        'session_security_history.expected_generation' => 'foundation.session-security-history.expected-generation',
        'session_security_history.actual_generation' => 'foundation.session-security-history.actual-generation',
        'session_security_history.reason' => 'foundation.session-security-history.reason',
        'session_security_history.recorded_at' => 'foundation.session-security-history.recorded-at',
    ];

    /** @var array<string, string> Explicit development-controlled baseline for each inventoried field. */
    private const BASELINES = [
        // Groups 03 and 05 protect Account identity, binding and lifecycle evidence. Group 13 protects retained History.
        'user_masters.id' => 'sensitive',
        'user_masters.user_code' => 'sensitive',
        'user_masters.email' => 'sensitive',
        'user_masters.email_verified' => 'sensitive',
        'user_masters.email_login_enabled' => 'sensitive',
        'user_masters.username' => 'sensitive',
        'user_masters.username_login_enabled' => 'sensitive',
        'user_masters.mobile' => 'sensitive',
        'user_masters.mobile_verified' => 'sensitive',
        'user_masters.mobile_login_enabled' => 'sensitive',
        'user_masters.state' => 'sensitive',
        'user_masters.version' => 'sensitive',
        'user_masters.lifecycle_operation_id' => 'sensitive',
        'user_masters.lifecycle_actor' => 'sensitive',
        'user_masters.lifecycle_reason' => 'sensitive',
        'user_masters.lifecycle_at' => 'sensitive',
        'user_masters.created_at' => 'sensitive',
        'user_masters.updated_at' => 'sensitive',
        'user_account_history.operation_id' => 'sensitive',
        'user_account_history.user_id' => 'sensitive',
        'user_account_history.prior_state' => 'sensitive',
        'user_account_history.next_state' => 'sensitive',
        'user_account_history.version' => 'sensitive',
        'user_account_history.actor_reference' => 'sensitive',
        'user_account_history.reason' => 'sensitive',
        'user_account_history.effective_at' => 'sensitive',
        'user_account_history.recorded_at' => 'sensitive',
        'credential_identities.user_id' => 'sensitive',
        'credential_identities.password_hash' => 'sensitive',
        'credential_identities.established_at' => 'sensitive',
        'credential_identities.generation' => 'sensitive',
        'credential_identities.mfa_reenrollment_required' => 'sensitive',
        'credential_identities.user_activation_generation' => 'sensitive',
        'password_history.id' => 'sensitive',
        'password_history.user_id' => 'sensitive',
        'password_history.hash' => 'sensitive',
        'password_history.created_at' => 'sensitive',
        'otp_channels.user_id' => 'sensitive',
        'otp_channels.purpose' => 'sensitive',
        'otp_channels.resends' => 'sensitive',
        'otp_channels.last_issued_at' => 'sensitive',
        'otp_channels.blocked_until' => 'sensitive',
        'otp_issues.id' => 'sensitive',
        'otp_issues.user_id' => 'sensitive',
        'otp_issues.purpose' => 'sensitive',
        'otp_issues.verifier' => 'sensitive',
        'otp_issues.wrong_attempts' => 'sensitive',
        'otp_issues.expires_at' => 'sensitive',
        'otp_issues.consumed_at' => 'sensitive',
        'otp_issues.created_at' => 'sensitive',
        'restricted_security_flows.id' => 'sensitive',
        'restricted_security_flows.user_id' => 'sensitive',
        'restricted_security_flows.purpose' => 'sensitive',
        'restricted_security_flows.context_kind' => 'sensitive',
        'restricted_security_flows.business_id' => 'sensitive',
        'restricted_security_flows.secret_verifier' => 'sensitive',
        'restricted_security_flows.mode' => 'sensitive',
        'restricted_security_flows.otp_verified' => 'sensitive',
        'restricted_security_flows.temporary_verified' => 'sensitive',
        'restricted_security_flows.temporary_verifier' => 'sensitive',
        'restricted_security_flows.credential_generation' => 'sensitive',
        'restricted_security_flows.failures' => 'sensitive',
        'restricted_security_flows.expires_at' => 'sensitive',
        'restricted_security_flows.ended_at' => 'sensitive',
        'restricted_security_flows.created_at' => 'sensitive',
        'restricted_security_flows.admission_identity_id' => 'sensitive',
        'restricted_security_flows.admission_binding' => 'sensitive',
        'restricted_security_flows.admission_mfa' => 'sensitive',
        'restricted_security_flows.recovery_mfa_verified' => 'sensitive',
        'restricted_security_flows.recovery_password_completed' => 'sensitive',
        'restricted_security_flows.recovery_channel' => 'sensitive',
        'restricted_security_flows.recovery_destination_verifier' => 'sensitive',
        'restricted_security_flows.temporary_expires_at' => 'sensitive',
        'restricted_security_flows.setup_policy' => 'sensitive',
        'totp_authenticators.user_id' => 'sensitive',
        'totp_authenticators.encrypted_secret' => 'sensitive',
        'totp_authenticators.last_step' => 'sensitive',
        'totp_authenticators.enrolled_at' => 'sensitive',
        'totp_challenge_state.user_id' => 'sensitive',
        'totp_challenge_state.failed_attempts' => 'sensitive',
        'totp_challenge_state.window_started_at' => 'sensitive',
        'totp_challenge_state.blocked_until' => 'sensitive',
        'totp_challenge_state.last_success_at' => 'sensitive',
        'normal_sessions.id' => 'sensitive',
        'normal_sessions.identity_id' => 'sensitive',
        'normal_sessions.client' => 'normal',
        'normal_sessions.instance_key' => 'sensitive',
        'normal_sessions.host_key' => 'sensitive',
        'normal_sessions.host_generation' => 'sensitive',
        'normal_sessions.secret_verifier' => 'sensitive',
        'normal_sessions.generation' => 'sensitive',
        'normal_sessions.credential_generation' => 'sensitive',
        'normal_sessions.instance_generation' => 'sensitive',
        'normal_sessions.mfa_proved' => 'sensitive',
        'normal_sessions.state' => 'sensitive',
        'normal_sessions.authenticated_at' => 'sensitive',
        'normal_sessions.last_activity_at' => 'sensitive',
        'normal_sessions.idle_deadline' => 'sensitive',
        'normal_sessions.absolute_deadline' => 'sensitive',
        'normal_sessions.policy_absolute_deadline' => 'sensitive',
        'normal_sessions.ended_at' => 'sensitive',
        'normal_sessions.end_reason' => 'sensitive',
        'retired_session_verifiers.session_id' => 'sensitive',
        'retired_session_verifiers.verifier' => 'sensitive',
        'retired_session_verifiers.retired_at' => 'sensitive',
        'account_session_identities.id' => 'sensitive',
        'account_session_identities.user_id' => 'sensitive',
        'account_session_identities.context_kind' => 'sensitive',
        'account_session_identities.business_id' => 'sensitive',
        'account_session_identities.created_at' => 'sensitive',
        'authenticator_history.flow_id' => 'sensitive',
        'authenticator_history.event' => 'sensitive',
        'authenticator_history.recorded_at' => 'sensitive',
        'session_security_history.id' => 'sensitive',
        'session_security_history.attempt_id' => 'sensitive',
        'session_security_history.attempt_owner' => 'sensitive',
        'session_security_history.account_id' => 'sensitive',
        'session_security_history.attempt_context' => 'sensitive',
        'session_security_history.session_id' => 'sensitive',
        'session_security_history.identity_id' => 'sensitive',
        'session_security_history.operation' => 'sensitive',
        'session_security_history.outcome' => 'sensitive',
        'session_security_history.expected_generation' => 'sensitive',
        'session_security_history.actual_generation' => 'sensitive',
        'session_security_history.reason' => 'sensitive',
        'session_security_history.recorded_at' => 'sensitive',
    ];

    public static function registry(): DataElementRegistry
    {
        $registry = new DataElementRegistry;
        $definitions = [
            'user_masters' => [
                'id' => false,
                'user_code' => false,
                'email' => false,
                'email_verified' => false,
                'email_login_enabled' => false,
                'username' => false,
                'username_login_enabled' => false,
                'mobile' => false,
                'mobile_verified' => false,
                'mobile_login_enabled' => false,
                'state' => false,
                'version' => false,
                'lifecycle_operation_id' => false,
                'lifecycle_actor' => false,
                'lifecycle_reason' => false,
                'lifecycle_at' => false,
                'created_at' => false,
                'updated_at' => false,
            ],
            'user_account_history' => [
                'operation_id' => false,
                'user_id' => false,
                'prior_state' => false,
                'next_state' => false,
                'version' => false,
                'actor_reference' => false,
                'reason' => false,
                'effective_at' => false,
                'recorded_at' => false,
            ],
            'credential_identities' => ['user_id' => false, 'password_hash' => true, 'established_at' => false,
                'generation' => false, 'mfa_reenrollment_required' => false, 'user_activation_generation' => false],
            'password_history' => ['id' => false, 'user_id' => false, 'hash' => true, 'created_at' => false],
            'otp_channels' => ['user_id' => false, 'purpose' => false, 'resends' => false, 'last_issued_at' => false, 'blocked_until' => false],
            'otp_issues' => ['id' => false, 'user_id' => false, 'purpose' => false, 'verifier' => true,
                'wrong_attempts' => false, 'expires_at' => false, 'consumed_at' => false, 'created_at' => false],
            'restricted_security_flows' => ['id' => false, 'user_id' => false, 'purpose' => false, 'context_kind' => false,
                'business_id' => false, 'secret_verifier' => true, 'mode' => false, 'otp_verified' => false,
                'temporary_verified' => false, 'temporary_verifier' => true, 'credential_generation' => false,
                'failures' => false, 'expires_at' => false, 'ended_at' => false, 'created_at' => false,
                'admission_identity_id' => false, 'admission_binding' => true, 'admission_mfa' => false,
                'recovery_mfa_verified' => false, 'recovery_password_completed' => false,
                'recovery_channel' => false, 'recovery_destination_verifier' => true,
                'temporary_expires_at' => false, 'setup_policy' => false],
            'totp_authenticators' => ['user_id' => false, 'encrypted_secret' => true, 'last_step' => false,
                'enrolled_at' => false],
            'totp_challenge_state' => ['user_id' => false, 'failed_attempts' => false, 'window_started_at' => false,
                'blocked_until' => false, 'last_success_at' => false],
            'normal_sessions' => ['id' => false, 'identity_id' => false, 'client' => false, 'instance_key' => false,
                'host_key' => false, 'host_generation' => false, 'secret_verifier' => true, 'generation' => false,
                'credential_generation' => false, 'instance_generation' => false, 'mfa_proved' => false, 'state' => false,
                'authenticated_at' => false, 'last_activity_at' => false, 'idle_deadline' => false,
                'absolute_deadline' => false, 'policy_absolute_deadline' => false, 'ended_at' => false, 'end_reason' => false],
            'retired_session_verifiers' => ['session_id' => false, 'verifier' => true, 'retired_at' => false],
            'account_session_identities' => ['id' => false, 'user_id' => false, 'context_kind' => false,
                'business_id' => false, 'created_at' => false],
            'authenticator_history' => ['flow_id' => false, 'event' => false, 'recorded_at' => false],
            'session_security_history' => ['id' => false, 'attempt_id' => false, 'attempt_owner' => false,
                'account_id' => false, 'attempt_context' => false, 'session_id' => false, 'identity_id' => false,
                'operation' => false, 'outcome' => false, 'expected_generation' => false,
                'actual_generation' => false, 'reason' => false, 'recorded_at' => false],
        ];

        foreach ($definitions as $resource => $fields) {
            // No current Foundation Resource minimum exceeds its independently classified fields.
            // Register the boundary explicitly so future Resource strengthening cannot be skipped.
            $registry->registerResource($resource, 'normal', source: 'GF-04B Foundation Resource '.$resource);
            foreach ($fields as $field => $nonDisclosable) {
                $key = $resource.'.'.$field;
                $classification = self::required(self::BASELINES, $key, 'Foundation data element has no explicit baseline classification.');
                $identity = self::required(self::IDENTITIES, $key, 'Foundation data element has no stable semantic identity.');
                $operations = $resource !== 'normal_sessions' ? [] : match ($field) {
                    'id' => ['sessions.view_other', 'sessions.review_revoke_other', 'sessions.review_bulk_revoke'],
                    'client' => ['sessions.view_other'],
                    'generation' => ['sessions.review_revoke_other', 'sessions.review_bulk_revoke'],
                    'state' => ['sessions.view_other', 'sessions.revoke_other', 'sessions.bulk_revoke',
                        'sessions.review_revoke_other', 'sessions.review_bulk_revoke'],
                    default => [],
                };
                if ($resource === 'session_security_history') {
                    $operations = ['security_history.view_other'];
                }
                // Session client is Normal operational metadata eligible for exact Organization strengthening.
                $registry->register(new DataElement($resource, $field, $classification, $nonDisclosable, $identity,
                    customerCustomizable: $resource === 'normal_sessions' && $field === 'client',
                    clearanceOperations: $operations,
                    source: 'GF-04B Foundation '.$resource,
                    use: $nonDisclosable ? 'protected proof or verifier material' : 'exact '.$resource.' operational field'));
            }
        }

        // The own-session projection is a safe, account-bound operational view. It exposes
        // only sessions selected for the authenticated holder, never a bearer verifier.
        $registry->registerResource('own_session_projection', 'normal', source: 'GF-04B own-session projection');
        $registry->registerResource('clearance_history_projection', 'normal', source: 'GF-04B clearance history summary');
        $registry->registerResource('classification_history_projection', 'normal', source: 'GF-04B classification history summary');
        $registry->registerResource('remaining_clearance_source_projection', 'normal', source: 'GF-04B remaining source summary');
        $registry->registerResource('authority_history_projection', 'normal', source: 'GF-04B authority history summary');
        $registry->register(new DataElement('own_session_projection', 'id', 'normal',
            identity: 'foundation.own-session-projection.id', source: 'GF-04B own-session projection',
            use: 'authenticated holder Session selection'));
        $registry->register(new DataElement('own_session_projection', 'client', 'normal',
            identity: 'foundation.own-session-projection.client', source: 'GF-04B own-session projection',
            use: 'optional authenticated holder client label'));
        $registry->register(new DataElement('own_session_projection', 'current', 'normal',
            identity: 'foundation.own-session-projection.current', baselineHistory: [
                ['version' => 1, 'classification' => 'sensitive', 'provenance' => 'GF-04B initial marker'],
                ['version' => 2, 'classification' => 'normal', 'provenance' => 'GF-04B exact own-session safe projection'],
            ], source: 'GF-04B own-session projection', use: 'current authenticated Session marker'));
        // Safe management summaries contain no protected source snapshot, actor, reason,
        // secret or subject data. Exact current management/review authority still gates them.
        foreach (['version', 'event', 'state', 'recorded_at'] as $field) {
            self::registerSafeProjection($registry, 'clearance_history_projection', $field);
        }
        foreach (['version', 'event', 'recorded_at'] as $field) {
            self::registerSafeProjection($registry, 'classification_history_projection', $field);
        }
        self::registerSafeProjection($registry, 'remaining_clearance_source_projection', 'id', false);
        foreach (['version', 'action', 'effective_at'] as $field) {
            self::registerSafeProjection($registry, 'authority_history_projection', $field, false);
        }

        return $registry;
    }

    private static function registerSafeProjection(DataElementRegistry $registry, string $resource, string $field,
        bool $reclassified = true): void
    {
        $identity = 'foundation.'.str_replace('_', '-', $resource).'.'.str_replace('_', '-', $field);
        $history = $reclassified ? [
            ['version' => 1, 'classification' => 'sensitive', 'provenance' => 'GF-04B initial projection'],
            ['version' => 2, 'classification' => 'normal', 'provenance' => 'GF-04B exact authorized safe summary'],
        ] : [];
        $registry->register(new DataElement($resource, $field, 'normal', identity: $identity, baselineHistory: $history,
            source: 'GF-04B bounded management projection', use: 'authorized safe summary '.$resource.'.'.$field));
    }

    /** @param array<string, string> $definitions */
    private static function required(array $definitions, string $key, string $message): string
    {
        $value = $definitions[$key] ?? null;
        if (! is_string($value)) {
            throw new \LogicException($message);
        }

        return $value;
    }
}
