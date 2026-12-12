<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Explicit field-by-field inventory for protected authentication and session resources. */
final class FoundationDataElements
{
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
                $identity = 'foundation.'.str_replace('_', '-', $resource).'.'.str_replace('_', '-', $field);
                $registry->register(new DataElement($resource, $field, $classification, $nonDisclosable, $identity));
            }
        }

        return $registry;
    }
}
