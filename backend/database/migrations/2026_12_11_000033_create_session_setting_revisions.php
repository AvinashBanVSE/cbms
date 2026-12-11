<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE session_setting_revisions (
    scope_id uuid NOT NULL,
    scope_kind varchar(20) NOT NULL,
    portal_id uuid GENERATED ALWAYS AS (CASE WHEN scope_kind = 'main' THEN scope_id END) STORED
        REFERENCES main_portal_identity (id) ON DELETE RESTRICT,
    business_id uuid GENERATED ALWAYS AS (CASE WHEN scope_kind <> 'main' THEN scope_id END) STORED,
    setting_key varchar(100) NOT NULL CHECK (setting_key ~ '^session[.][a-z][a-z0-9_]+$'),
    revision bigint NOT NULL CHECK (revision > 0),
    previous_revision bigint GENERATED ALWAYS AS (NULLIF(revision - 1, 0)) STORED,
    definition_version bigint NOT NULL CHECK (definition_version > 0),
    local_value bigint CHECK (local_value > 0),
    override_eligible boolean NOT NULL,
    locked_maximum bigint CHECK (locked_maximum > 0),
    attempt_id uuid NOT NULL,
    attempt_owner varchar(100) GENERATED ALWAYS AS ('security') STORED,
    attempt_context varchar(100) GENERATED ALWAYS AS (scope_id::text) STORED,
    recorded_at timestamptz NOT NULL,
    PRIMARY KEY (scope_id, scope_kind, setting_key, revision),
    UNIQUE (attempt_id, scope_id, scope_kind, setting_key),
    FOREIGN KEY (attempt_id, attempt_owner, attempt_context)
        REFERENCES execution_attempts (id, owner, context_key) ON DELETE RESTRICT,
    FOREIGN KEY (business_id, scope_kind) REFERENCES business_entities (id, kind) ON DELETE RESTRICT,
    FOREIGN KEY (scope_id, scope_kind, setting_key, previous_revision)
        REFERENCES session_setting_revisions (scope_id, scope_kind, setting_key, revision) ON DELETE RESTRICT,
    CHECK (scope_kind IN ('main', 'provider', 'organization', 'distributor', 'shop')),
    CHECK (
        (scope_kind = 'main' AND NOT override_eligible AND locked_maximum IS NOT NULL
            AND (local_value IS NULL OR local_value <= locked_maximum))
        OR (scope_kind <> 'main' AND locked_maximum IS NULL)
    )
);
CREATE FUNCTION cbms_session_settings_require_audit() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM execution_attempts attempt
        JOIN mandatory_audit audit ON audit.attempt_id = attempt.id
        WHERE attempt.id = NEW.attempt_id AND attempt.status = 'committed' AND audit.event = attempt.operation
    ) THEN
        RAISE EXCEPTION 'Session setting revision requires committed audit evidence';
    END IF;
    RETURN NULL;
END
$$;
CREATE CONSTRAINT TRIGGER session_setting_revisions_require_audit AFTER INSERT ON session_setting_revisions
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_session_settings_require_audit();
ALTER TABLE session_setting_revisions ENABLE ROW LEVEL SECURITY;
CREATE FUNCTION cbms_session_settings_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Session setting revisions are append only';
END
$$;
CREATE TRIGGER session_setting_revisions_no_change BEFORE UPDATE OR DELETE ON session_setting_revisions
    FOR EACH ROW EXECUTE FUNCTION cbms_session_settings_immutable();
CREATE TRIGGER session_setting_revisions_no_truncate BEFORE TRUNCATE ON session_setting_revisions
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_session_settings_immutable();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE session_setting_revisions; DROP FUNCTION cbms_session_settings_immutable(), cbms_session_settings_require_audit()');
    }
};
