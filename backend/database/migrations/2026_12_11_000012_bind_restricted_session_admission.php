<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restricted_security_flows', function (Blueprint $table): void {
            $table->uuid('admission_identity_id')->nullable();
            $table->char('admission_binding', 64)->nullable();
            $table->boolean('admission_mfa')->default(false);
            $table->foreign('admission_identity_id')->references('id')->on('account_session_identities')->restrictOnDelete();
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE restricted_security_flows DROP CONSTRAINT restricted_proof_shape;
ALTER TABLE restricted_security_flows ADD CONSTRAINT restricted_proof_shape CHECK (
    credential_generation > 0 AND failures BETWEEN 0 AND 5 AND created_at < expires_at AND
    context_kind IN ('main', 'provider', 'customer') AND
    ((purpose = 'session-admission' AND mode IS NULL AND admission_identity_id IS NOT NULL
        AND admission_binding IS NOT NULL AND expires_at <= created_at + interval '5 minutes')
        OR (admission_identity_id IS NULL AND admission_binding IS NULL AND NOT admission_mfa
            AND ((purpose = 'initial-setup' AND mode IS NOT NULL AND mode IN ('otp', 'temporary', 'both'))
             OR (purpose IN ('mfa-enrollment', 'password-change', 'mfa-replacement', 'mfa-disable') AND mode IS NULL))))
);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Restricted admission history must not be discarded.');
    }
};
