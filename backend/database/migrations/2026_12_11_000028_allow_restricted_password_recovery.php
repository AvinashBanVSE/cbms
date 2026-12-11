<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE restricted_security_flows ADD COLUMN recovery_mfa_verified boolean NOT NULL DEFAULT false;
ALTER TABLE restricted_security_flows ADD CONSTRAINT recovery_mfa_purpose
    CHECK (NOT recovery_mfa_verified OR purpose = 'credential-recovery');
ALTER TABLE restricted_security_flows DROP CONSTRAINT restricted_proof_shape;
ALTER TABLE restricted_security_flows ADD CONSTRAINT restricted_proof_shape CHECK (
    credential_generation > 0 AND failures BETWEEN 0 AND 5 AND created_at < expires_at AND
    context_kind IN ('main', 'provider', 'customer') AND
    ((purpose = 'session-admission' AND mode IS NULL AND admission_identity_id IS NOT NULL
        AND admission_binding IS NOT NULL AND expires_at <= created_at + interval '5 minutes')
        OR (admission_identity_id IS NULL AND admission_binding IS NULL AND NOT admission_mfa
            AND ((purpose = 'initial-setup' AND mode IS NOT NULL AND mode IN ('otp', 'temporary', 'both'))
             OR (purpose IN ('mfa-enrollment', 'password-change', 'mfa-replacement', 'mfa-disable') AND mode IS NULL)
             OR (purpose = 'credential-recovery' AND mode IS NOT NULL AND mode = 'self-password'))))
);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Credential recovery evidence must not be discarded.');
    }
};
