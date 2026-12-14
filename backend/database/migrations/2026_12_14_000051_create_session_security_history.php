<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE account_session_identities ADD CONSTRAINT account_session_identity_user UNIQUE (id, user_id);
ALTER TABLE normal_sessions ADD CONSTRAINT normal_session_exact_identity UNIQUE (id, identity_id);
CREATE TABLE session_security_history (
    id uuid PRIMARY KEY,
    attempt_id uuid NOT NULL,
    attempt_owner varchar(100) GENERATED ALWAYS AS ('security') STORED,
    account_id uuid NOT NULL REFERENCES user_masters (id) ON DELETE RESTRICT,
    attempt_context varchar(100) GENERATED ALWAYS AS (account_id::text) STORED,
    session_id uuid NOT NULL REFERENCES normal_sessions (id) ON DELETE RESTRICT,
    identity_id uuid NOT NULL,
    operation varchar(150) NOT NULL CHECK (operation IN ('sessions.revoke_other', 'sessions.bulk_revoke')),
    outcome varchar(40) NOT NULL CHECK (outcome IN ('revoked', 'expired', 'already_terminal', 'denied_ineligible')),
    expected_generation bigint NOT NULL CHECK (expected_generation > 0),
    actual_generation bigint NOT NULL CHECK (actual_generation > 0),
    reason varchar(150) NOT NULL CHECK (length(btrim(reason)) > 0),
    recorded_at timestamptz NOT NULL,
    UNIQUE (attempt_id, session_id),
    FOREIGN KEY (identity_id, account_id) REFERENCES account_session_identities (id, user_id) ON DELETE RESTRICT,
    FOREIGN KEY (session_id, identity_id) REFERENCES normal_sessions (id, identity_id) ON DELETE RESTRICT,
    FOREIGN KEY (attempt_id, attempt_owner, attempt_context)
        REFERENCES execution_attempts (id, owner, context_key) ON DELETE RESTRICT
);
CREATE INDEX session_security_history_account_time ON session_security_history (account_id, recorded_at DESC);
ALTER TABLE session_security_history ENABLE ROW LEVEL SECURITY;
CREATE FUNCTION cbms_session_security_history_require_audit() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM execution_attempts attempt
        JOIN mandatory_audit audit ON audit.attempt_id = attempt.id
        WHERE attempt.id = NEW.attempt_id AND attempt.owner = 'security'
          AND attempt.context_key = NEW.account_id::text AND attempt.status = 'committed'
          AND attempt.operation = NEW.operation AND audit.event = NEW.operation
    ) THEN
        RAISE EXCEPTION 'Session security history requires committed operation audit evidence';
    END IF;
    RETURN NULL;
END
$$;
CREATE CONSTRAINT TRIGGER session_security_history_require_audit AFTER INSERT ON session_security_history
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_session_security_history_require_audit();
CREATE FUNCTION cbms_session_security_history_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Session security history is append only';
END
$$;
CREATE TRIGGER session_security_history_no_change BEFORE UPDATE OR DELETE ON session_security_history
    FOR EACH ROW EXECUTE FUNCTION cbms_session_security_history_immutable();
CREATE TRIGGER session_security_history_no_truncate BEFORE TRUNCATE ON session_security_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_session_security_history_immutable();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE session_security_history; DROP FUNCTION cbms_session_security_history_immutable(), cbms_session_security_history_require_audit(); ALTER TABLE normal_sessions DROP CONSTRAINT normal_session_exact_identity; ALTER TABLE account_session_identities DROP CONSTRAINT account_session_identity_user');
    }
};
