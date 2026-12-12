<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE restricted_security_flows
    ADD COLUMN temporary_expires_at timestamptz(6),
    ADD COLUMN setup_policy jsonb,
    ADD CONSTRAINT restricted_flow_setup_validity CHECK (
        (temporary_expires_at IS NULL OR (purpose = 'initial-setup' AND created_at < temporary_expires_at))
        AND (setup_policy IS NULL OR (purpose = 'initial-setup' AND jsonb_typeof(setup_policy) = 'object'))
    );
CREATE TABLE totp_challenge_state (
    user_id uuid PRIMARY KEY REFERENCES user_masters(id) ON DELETE RESTRICT,
    failed_attempts smallint NOT NULL DEFAULT 0 CHECK (failed_attempts BETWEEN 0 AND 5),
    window_started_at timestamptz(6),
    blocked_until timestamptz(6),
    last_success_at timestamptz(6)
);
INSERT INTO totp_challenge_state (user_id, failed_attempts, window_started_at)
SELECT user_id, failed_attempts, window_started_at FROM totp_authenticators;
ALTER TABLE totp_authenticators DROP COLUMN failed_attempts, DROP COLUMN window_started_at;
ALTER TABLE totp_challenge_state ENABLE ROW LEVEL SECURITY;
CREATE FUNCTION cbms_restricted_flow_policy_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.purpose = 'initial-setup' AND (NEW.setup_policy IS NULL OR
            ((NEW.mode IN ('temporary', 'both')) IS DISTINCT FROM (NEW.temporary_expires_at IS NOT NULL))) THEN
            RAISE EXCEPTION 'Initial setup validity snapshot is incomplete';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.user_id IS DISTINCT FROM OLD.user_id OR
       NEW.purpose IS DISTINCT FROM OLD.purpose OR NEW.context_kind IS DISTINCT FROM OLD.context_kind OR
       NEW.business_id IS DISTINCT FROM OLD.business_id OR
       NEW.mode IS DISTINCT FROM OLD.mode OR NEW.expires_at IS DISTINCT FROM OLD.expires_at OR
       NEW.temporary_expires_at IS DISTINCT FROM OLD.temporary_expires_at OR NEW.setup_policy IS DISTINCT FROM OLD.setup_policy OR
       NEW.created_at IS DISTINCT FROM OLD.created_at THEN
        RAISE EXCEPTION 'Restricted flow identity and validity snapshot are immutable';
    END IF;
    IF OLD.purpose = 'initial-setup' AND NEW.credential_generation IS DISTINCT FROM OLD.credential_generation THEN
        RAISE EXCEPTION 'Initial setup credential generation is immutable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER restricted_flow_policy_guard BEFORE INSERT OR UPDATE ON restricted_security_flows
    FOR EACH ROW EXECUTE FUNCTION cbms_restricted_flow_policy_guard();
CREATE FUNCTION cbms_totp_block_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.user_id IS DISTINCT FROM OLD.user_id OR
       (OLD.blocked_until IS NOT NULL AND (NEW.blocked_until IS NULL OR NEW.blocked_until < OLD.blocked_until)
           AND (NEW.window_started_at IS NULL OR NEW.window_started_at < OLD.blocked_until)
           AND (NEW.last_success_at IS NULL OR NEW.last_success_at < OLD.blocked_until)) THEN
        RAISE EXCEPTION 'Active TOTP challenge restriction cannot be cleared';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER totp_challenge_state_guard BEFORE UPDATE ON totp_challenge_state
    FOR EACH ROW EXECUTE FUNCTION cbms_totp_block_guard();
SQL);
    }

    public function down(): void
    {
        throw new \RuntimeException('Initial credential validity and account-wide TOTP security evidence must not be discarded.');
    }
};
