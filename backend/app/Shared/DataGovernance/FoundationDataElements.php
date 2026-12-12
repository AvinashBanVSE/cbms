<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Explicit field-by-field inventory for protected authentication and session resources. */
final class FoundationDataElements
{
    /** @var array<string, string> Stable semantic IDs retained across technical field/resource renames. */
    private const IDENTITIES = [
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
    ];

    public static function registry(): DataElementRegistry
    {
        $registry = new DataElementRegistry;
        $definitions = [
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
        ];

        foreach ($definitions as $resource => $fields) {
            foreach ($fields as $field => $nonDisclosable) {
                // The protocol's client label is operational metadata; its authenticated session data remains Sensitive.
                $classification = $resource === 'normal_sessions' && $field === 'client' ? 'normal' : 'sensitive';
                $identity = self::IDENTITIES[$resource.'.'.$field]
                    ?? throw new \LogicException('Foundation data element has no stable semantic identity.');
                $registry->register(new DataElement($resource, $field, $classification, $nonDisclosable, $identity));
            }
        }

        return $registry;
    }
}
