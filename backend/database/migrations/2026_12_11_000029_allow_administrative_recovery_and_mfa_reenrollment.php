<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE credential_identities ADD COLUMN mfa_reenrollment_required boolean NOT NULL DEFAULT false;
ALTER TABLE restricted_security_flows ADD COLUMN recovery_password_completed boolean NOT NULL DEFAULT false;
ALTER TABLE restricted_security_flows ADD CONSTRAINT recovery_password_completion_shape
    CHECK (NOT recovery_password_completed OR (purpose = 'credential-recovery' AND mode IS NOT NULL AND mode = 'admin-combined'));
ALTER TABLE authenticator_history DROP CONSTRAINT authenticator_event_shape;
ALTER TABLE authenticator_history ADD CONSTRAINT authenticator_event_shape CHECK (
    event IN ('Authenticator enrolled', 'Authenticator replaced', 'Authenticator disabled', 'Authenticator recovered')
);
ALTER TABLE restricted_security_flows DROP CONSTRAINT restricted_proof_shape;
ALTER TABLE restricted_security_flows ADD CONSTRAINT restricted_proof_shape CHECK (
    credential_generation > 0 AND failures BETWEEN 0 AND 5 AND created_at < expires_at AND
    context_kind IN ('main', 'provider', 'customer') AND
    ((purpose = 'session-admission' AND mode IS NULL AND admission_identity_id IS NOT NULL
        AND admission_binding IS NOT NULL AND expires_at <= created_at + interval '5 minutes')
        OR (admission_identity_id IS NULL AND admission_binding IS NULL AND NOT admission_mfa
            AND ((purpose = 'initial-setup' AND mode IS NOT NULL AND mode IN ('otp', 'temporary', 'both'))
             OR (purpose IN ('mfa-enrollment', 'password-change', 'mfa-replacement', 'mfa-disable') AND mode IS NULL)
             OR (purpose = 'credential-recovery' AND mode IS NOT NULL AND mode IN ('self-password', 'admin-password', 'admin-authenticator', 'admin-combined')))))
);
CREATE OR REPLACE FUNCTION cbms_terminate_account_security() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    UPDATE credential_identities SET password_hash = NULL, established_at = NULL, generation = generation + 1, mfa_reenrollment_required = false
        WHERE user_id = NEW.id;
    DELETE FROM totp_authenticators WHERE user_id = NEW.id;
    UPDATE user_business_associations SET ended_at = GREATEST(NEW.lifecycle_at, created_at)
        WHERE user_id = NEW.id AND ended_at IS NULL;
    RETURN NULL;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Credential recovery evidence must not be discarded.');
    }
};
