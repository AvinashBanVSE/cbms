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
        Schema::create('authenticator_history', function (Blueprint $table): void {
            $table->uuid('flow_id')->primary();
            $table->string('event', 32);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('flow_id')->references('id')->on('restricted_security_flows')->restrictOnDelete();
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE restricted_security_flows DROP CONSTRAINT restricted_proof_shape;
ALTER TABLE restricted_security_flows ADD CONSTRAINT restricted_proof_shape CHECK (
    credential_generation > 0 AND failures BETWEEN 0 AND 5 AND created_at < expires_at AND
    context_kind IN ('main', 'provider', 'customer') AND
    ((purpose = 'initial-setup' AND mode IS NOT NULL AND mode IN ('otp', 'temporary', 'both'))
        OR (purpose IN ('mfa-enrollment', 'password-change', 'mfa-replacement', 'mfa-disable') AND mode IS NULL))
);
ALTER TABLE authenticator_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE authenticator_history ADD CONSTRAINT authenticator_event_shape CHECK (
    event IN ('Authenticator enrolled', 'Authenticator replaced', 'Authenticator disabled')
);
CREATE TRIGGER authenticator_history_immutable BEFORE UPDATE OR DELETE ON authenticator_history
    FOR EACH ROW EXECUTE FUNCTION cbms_account_history_preserved();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Authenticator history must not be discarded.');
    }
};
