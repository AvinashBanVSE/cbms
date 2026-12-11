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
            $table->unsignedBigInteger('credential_generation');
            $table->unsignedSmallInteger('failures')->default(0);
        });
        Schema::table('normal_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('credential_generation');
            $table->unsignedBigInteger('instance_generation')->nullable();
        });
        Schema::create('retired_session_verifiers', function (Blueprint $table): void {
            $table->uuid('session_id');
            $table->char('verifier', 64);
            $table->timestampTz('retired_at', 6);
            $table->primary(['session_id', 'verifier']);
            $table->foreign('session_id')->references('id')->on('normal_sessions')->restrictOnDelete();
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE retired_session_verifiers ENABLE ROW LEVEL SECURITY;
ALTER TABLE normal_sessions ADD CONSTRAINT session_generation_bounds CHECK (
    credential_generation > 0 AND idle_deadline <= absolute_deadline AND
    last_activity_at >= authenticated_at AND
    ((client = 'web' AND host_generation > 0 AND instance_key IS NULL AND instance_generation IS NULL)
        OR (client <> 'web' AND instance_generation IS NOT NULL AND instance_generation > 0))
);
ALTER TABLE restricted_security_flows ADD CONSTRAINT restricted_proof_shape CHECK (
    credential_generation > 0 AND failures BETWEEN 0 AND 5 AND created_at < expires_at AND
    context_kind IN ('main', 'provider', 'customer') AND
    ((purpose = 'initial-setup' AND mode IS NOT NULL AND mode IN ('otp', 'temporary', 'both'))
        OR (purpose = 'mfa-enrollment' AND mode IS NULL))
);
CREATE UNIQUE INDEX one_open_security_flow_per_purpose ON restricted_security_flows(user_id, purpose)
    WHERE ended_at IS NULL;
ALTER TABLE otp_channels ADD CONSTRAINT otp_resend_bounds CHECK (resends BETWEEN 0 AND 3);
ALTER TABLE otp_issues ADD CONSTRAINT otp_attempt_bounds CHECK (wrong_attempts BETWEEN 0 AND 5);
CREATE FUNCTION cbms_security_session_generation_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.credential_generation <> OLD.credential_generation OR
        NEW.instance_generation IS DISTINCT FROM OLD.instance_generation OR
        NEW.last_activity_at < OLD.last_activity_at OR
        (NEW.secret_verifier IS DISTINCT FROM OLD.secret_verifier AND NEW.generation <> OLD.generation + 1) OR
        (NEW.secret_verifier IS NOT DISTINCT FROM OLD.secret_verifier AND NEW.generation <> OLD.generation) THEN
        RAISE EXCEPTION 'Session generation or activity invalid';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER security_session_generation_guard BEFORE UPDATE ON normal_sessions
    FOR EACH ROW EXECUTE FUNCTION cbms_security_session_generation_guard();
CREATE FUNCTION cbms_security_account_state_fence() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE stamp timestamptz := clock_timestamp();
BEGIN
    IF NEW.state IN ('Locked', 'Suspended', 'Deactivated', 'Terminated') THEN
        UPDATE restricted_security_flows SET ended_at = stamp, secret_verifier = repeat('0', 64), temporary_verifier = NULL
            WHERE user_id = NEW.id AND ended_at IS NULL;
        UPDATE otp_issues SET consumed_at = stamp, verifier = repeat('0', 64)
            WHERE user_id = NEW.id AND consumed_at IS NULL;
    END IF;
    IF NEW.state IN ('Suspended', 'Deactivated', 'Terminated') THEN
        UPDATE normal_sessions s SET ended_at = stamp,
            state = CASE WHEN LEAST(idle_deadline, absolute_deadline) <= stamp THEN 'Expired' ELSE 'Revoked' END,
            end_reason = CASE WHEN LEAST(idle_deadline, absolute_deadline) <= stamp THEN 'Effective deadline' ELSE 'Account state changed' END
        WHERE s.state = 'Active' AND EXISTS (SELECT FROM account_session_identities i WHERE i.id = s.identity_id AND i.user_id = NEW.id);
    END IF;
    RETURN NULL;
END $$;
CREATE TRIGGER security_account_state_fence AFTER UPDATE OF state ON user_masters
    FOR EACH ROW WHEN (OLD.state IS DISTINCT FROM NEW.state) EXECUTE FUNCTION cbms_security_account_state_fence();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Proof and session history must not be discarded.');
    }
};
