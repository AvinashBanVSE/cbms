<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE authorization_restrictions (
    id uuid PRIMARY KEY,
    kind text NOT NULL CHECK (kind IN ('deny','exception')),
    parent_id uuid REFERENCES authorization_restrictions (id),
    subject_id uuid NOT NULL REFERENCES user_masters (id),
    permission_id uuid NOT NULL REFERENCES authorization_permissions (id),
    context_id uuid NOT NULL,
    governor_id uuid NOT NULL,
    anchor_id uuid NOT NULL,
    selector text NOT NULL CHECK (selector IN ('Self','Selected','Snapshot','Dynamic')),
    targets jsonb NOT NULL CHECK (jsonb_typeof(targets) = 'array'),
    record_family text CHECK (record_family IN ('mapping','support','session')),
    record_account_id uuid REFERENCES user_masters (id),
    creator_id uuid NOT NULL REFERENCES user_masters (id),
    provenance text NOT NULL CHECK (btrim(provenance) <> ''),
    state text NOT NULL CHECK (state IN ('Scheduled','Active','Suspended','Expired','Revoked','Terminated')),
    starts_at timestamptz NOT NULL,
    ends_at timestamptz CHECK (ends_at > starts_at),
    version integer NOT NULL CHECK (version > 0),
    CHECK ((kind = 'deny') = (parent_id IS NULL)),
    CHECK (kind <> 'deny' OR state <> 'Suspended'),
    CHECK (selector <> 'Dynamic' OR (kind = 'deny' AND record_family IS NULL)),
    CHECK ((record_family IS NULL) = (record_account_id IS NULL))
);
CREATE INDEX authorization_restriction_lookup ON authorization_restrictions (subject_id, context_id, permission_id);
CREATE INDEX authorization_exception_parent ON authorization_restrictions (parent_id) WHERE parent_id IS NOT NULL;
CREATE TABLE authorization_delegation_eligibility (
    permission_id uuid NOT NULL REFERENCES authorization_permissions(id),
    kind text NOT NULL CHECK (kind IN ('operational','administrative')),
    context_kind text NOT NULL CHECK (context_kind IN ('main','provider','organization','distributor','shop')),
    max_seconds integer NOT NULL CHECK (max_seconds > 0),
    enabled boolean NOT NULL,
    managed_permissions jsonb NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(managed_permissions) = 'array'),
    PRIMARY KEY (permission_id, kind, context_kind)
);
CREATE TABLE authorization_delegations (
    id uuid PRIMARY KEY,
    kind text NOT NULL CHECK (kind IN ('operational','administrative')),
    issuer_id uuid NOT NULL REFERENCES user_masters(id),
    recipient_id uuid NOT NULL REFERENCES user_masters(id),
    issuer_context_id uuid NOT NULL,
    recipient_context_id uuid NOT NULL,
    operation_permission_id uuid NOT NULL REFERENCES authorization_permissions(id),
    operation_source_id uuid NOT NULL,
    delegation_source_id uuid NOT NULL,
    target_id uuid NOT NULL,
    state text NOT NULL CHECK (state IN ('Scheduled','Active','Suspended','Expired','Revoked','Terminated')),
    starts_at timestamptz NOT NULL,
    ends_at timestamptz NOT NULL CHECK (ends_at > starts_at),
    version integer NOT NULL CHECK (version > 0),
    CHECK (issuer_id <> recipient_id)
);
CREATE INDEX authorization_delegation_lookup ON authorization_delegations (recipient_id, recipient_context_id, operation_permission_id, target_id);
CREATE TABLE authorization_delegation_ceilings (
    delegation_id uuid NOT NULL REFERENCES authorization_delegations(id),
    managed_permission_id uuid NOT NULL REFERENCES authorization_permissions(id),
    grant_source_id uuid NOT NULL,
    PRIMARY KEY (delegation_id, managed_permission_id)
);
CREATE TABLE authorization_restoration_blocks (
    authority_id uuid NOT NULL,
    target_id uuid NOT NULL,
    reason text NOT NULL,
    recorded_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    PRIMARY KEY (authority_id, target_id, reason)
);
CREATE TABLE authorization_authority_history (
    authority_id uuid NOT NULL,
    version integer NOT NULL,
    actor_id uuid REFERENCES user_masters(id),
    action text NOT NULL,
    reason text NOT NULL CHECK (btrim(reason) <> ''),
    snapshot jsonb NOT NULL,
    effective_at timestamptz NOT NULL,
    PRIMARY KEY (authority_id, version)
);
CREATE TRIGGER authorization_history_fixed BEFORE UPDATE OR DELETE ON authorization_authority_history
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();

CREATE FUNCTION cbms_authority_revision_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Authority evidence cannot be deleted'; END IF;
    IF TG_OP = 'INSERT' AND (NEW.version <> 1 OR NEW.state NOT IN ('Scheduled','Active')) THEN
        RAISE EXCEPTION 'Invalid initial authority evidence';
    END IF;
    IF TG_OP = 'UPDATE' AND (
        OLD.state IN ('Expired','Revoked','Terminated')
        OR NEW.version <> OLD.version + 1
        OR (to_jsonb(NEW) - ARRAY['state','version','selector','targets','starts_at','ends_at','operation_source_id','delegation_source_id'])
            IS DISTINCT FROM
           (to_jsonb(OLD) - ARRAY['state','version','selector','targets','starts_at','ends_at','operation_source_id','delegation_source_id'])
    ) THEN RAISE EXCEPTION 'Invalid authority revision'; END IF;
    IF TG_TABLE_NAME = 'authorization_restrictions' THEN
        IF EXISTS (SELECT FROM protected_root_identity WHERE account_id = NEW.subject_id) THEN
            RAISE EXCEPTION 'Protected identity is outside ordinary restriction governance';
        END IF;
        IF NEW.parent_id IS NOT NULL AND NOT EXISTS (
            SELECT FROM authorization_restrictions p WHERE p.id = NEW.parent_id AND p.kind='deny'
              AND (p.subject_id,p.permission_id,p.governor_id,p.context_id,p.anchor_id)
                  = (NEW.subject_id,NEW.permission_id,NEW.governor_id,NEW.context_id,NEW.anchor_id)
        ) THEN RAISE EXCEPTION 'Exception requires the exact parent'; END IF;
    ELSE
        IF EXISTS (SELECT FROM protected_root_identity WHERE account_id IN (NEW.issuer_id,NEW.recipient_id)) THEN
            RAISE EXCEPTION 'Protected identity does not participate in ordinary delegation';
        END IF;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_restriction_revision BEFORE INSERT OR UPDATE OR DELETE ON authorization_restrictions
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_revision_guard();
CREATE TRIGGER authorization_delegation_revision BEFORE INSERT OR UPDATE OR DELETE ON authorization_delegations
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_revision_guard();

CREATE FUNCTION cbms_authority_account_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.state IS NOT DISTINCT FROM OLD.state OR NEW.state NOT IN ('Locked','Suspended','Deactivated','Terminated') THEN
        RETURN NEW;
    END IF;
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT id,id,'account' FROM authorization_restrictions
        WHERE kind='exception' AND subject_id=NEW.id AND state IN ('Scheduled','Active','Suspended')
        UNION ALL SELECT id,target_id,'account' FROM authorization_delegations
        WHERE NEW.state IN ('Locked','Suspended','Terminated') AND NEW.id IN (issuer_id,recipient_id)
          AND state IN ('Scheduled','Active','Suspended')
    ON CONFLICT DO NOTHING;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_review_account AFTER UPDATE OF state ON user_masters
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_account_review();

CREATE FUNCTION cbms_authority_eligibility_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR (OLD.enabled AND (NOT NEW.enabled OR OLD.max_seconds > NEW.max_seconds)) THEN
        INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
            SELECT id,target_id,'eligibility' FROM authorization_delegations
            WHERE operation_permission_id = OLD.permission_id AND kind = OLD.kind
              AND state IN ('Scheduled','Active','Suspended')
        ON CONFLICT DO NOTHING;
    END IF;
    RETURN NULL;
END $$;
CREATE TRIGGER authorization_review_eligibility AFTER UPDATE OR DELETE ON authorization_delegation_eligibility
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_eligibility_review();
SQL);
        foreach (['restrictions', 'delegation_eligibility', 'delegations', 'delegation_ceilings', 'restoration_blocks', 'authority_history'] as $table) {
            DB::statement("ALTER TABLE authorization_{$table} ENABLE ROW LEVEL SECURITY");
        }
    }

    public function down(): void
    {
        throw new LogicException('Authorization history requires governed recovery.');
    }
};
