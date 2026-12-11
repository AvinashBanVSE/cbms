<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE authorization_delegations ADD COLUMN operation_sources jsonb;
ALTER TABLE authorization_delegations DISABLE TRIGGER authorization_delegation_revision;
UPDATE authorization_delegations SET operation_sources=jsonb_build_object(operation_permission_id::text,operation_source_id::text);
ALTER TABLE authorization_delegations ENABLE TRIGGER authorization_delegation_revision;
ALTER TABLE authorization_delegations ALTER COLUMN operation_sources SET NOT NULL;
ALTER TABLE authorization_delegations ADD CHECK (jsonb_typeof(operation_sources)='object');

CREATE OR REPLACE FUNCTION cbms_authority_source_withdrawal() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL THEN RETURN NULL; END IF;
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.id,'independent-source' FROM authorization_delegations d
        WHERE d.state IN ('Scheduled','Active','Suspended') AND (NEW.id=d.delegation_source_id
            OR (d.kind='administrative' AND NEW.id=d.operation_source_id))
        UNION ALL
        SELECT d.id,d.id,'managed:'||s.key FROM authorization_delegations d
        CROSS JOIN LATERAL jsonb_each_text(d.operation_sources) s
        WHERE d.state IN ('Scheduled','Active','Suspended') AND d.kind='operational' AND s.value=NEW.id::text
        UNION ALL
        SELECT d.id,d.id,'managed:'||c.managed_permission_id::text
        FROM authorization_delegations d JOIN authorization_delegation_ceilings c ON c.delegation_id=d.id
        WHERE d.state IN ('Scheduled','Active','Suspended') AND c.grant_source_id=NEW.id
    ON CONFLICT DO NOTHING;
    RETURN NULL;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_role_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.id,'independent-source' FROM authorization_delegations d
        JOIN authorization_role_assignments a ON a.id=d.delegation_source_id
        WHERE a.role_id=NEW.role_id AND a.ended_at IS NULL AND d.state IN ('Scheduled','Active','Suspended')
          AND (NEW.state <> 'Active' OR NOT NEW.permission_ids ? (SELECT id::text FROM authorization_permissions WHERE operation_key='delegations.issue'))
        UNION ALL
        SELECT d.id,d.id,CASE WHEN d.kind='operational' THEN 'managed:'||s.key ELSE 'independent-source' END
        FROM authorization_delegations d CROSS JOIN LATERAL jsonb_each_text(d.operation_sources) s
        JOIN authorization_role_assignments a ON a.id::text=s.value
        WHERE a.role_id=NEW.role_id AND a.ended_at IS NULL AND d.state IN ('Scheduled','Active','Suspended')
          AND (NEW.state <> 'Active' OR NOT NEW.permission_ids ? s.key)
    ON CONFLICT DO NOTHING;
    RETURN NULL;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_eligibility_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP='DELETE' OR (OLD.enabled AND (NOT NEW.enabled OR OLD.max_seconds > NEW.max_seconds)) THEN
        INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
            SELECT id,id,CASE WHEN kind='operational' THEN 'managed:'||OLD.permission_id::text ELSE 'eligibility' END
            FROM authorization_delegations WHERE operation_sources ? OLD.permission_id::text AND kind=OLD.kind
              AND state IN ('Scheduled','Active','Suspended')
        ON CONFLICT DO NOTHING;
    ELSIF OLD.enabled AND NOT NEW.managed_permissions @> OLD.managed_permissions THEN
        INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
            SELECT d.id,d.id,'managed:'||c.managed_permission_id::text
            FROM authorization_delegations d JOIN authorization_delegation_ceilings c ON c.delegation_id=d.id
            WHERE d.operation_permission_id=OLD.permission_id AND d.kind=OLD.kind
              AND d.state IN ('Scheduled','Active','Suspended')
              AND OLD.managed_permissions ? c.managed_permission_id::text AND NOT NEW.managed_permissions ? c.managed_permission_id::text
        ON CONFLICT DO NOTHING;
    END IF;
    RETURN NULL;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_revision_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP='DELETE' THEN RAISE EXCEPTION 'Authority evidence cannot be deleted'; END IF;
    IF TG_OP='INSERT' AND (NEW.version<>1 OR NEW.state NOT IN ('Scheduled','Active')) THEN
        RAISE EXCEPTION 'Invalid initial authority evidence';
    END IF;
    IF TG_OP='UPDATE' AND (
        OLD.state IN ('Expired','Revoked','Terminated') OR NEW.version<>OLD.version+1
        OR (OLD.state='Active' AND NEW.state='Scheduled')
        OR (to_jsonb(NEW)-ARRAY['state','version','selector','targets','starts_at','ends_at','operation_sources','operation_source_id','delegation_source_id'])
            IS DISTINCT FROM
           (to_jsonb(OLD)-ARRAY['state','version','selector','targets','starts_at','ends_at','operation_sources','operation_source_id','delegation_source_id'])
    ) THEN RAISE EXCEPTION 'Invalid authority revision'; END IF;
    IF TG_TABLE_NAME='authorization_restrictions' THEN
        IF EXISTS (SELECT FROM protected_root_identity WHERE account_id=NEW.subject_id) THEN
            RAISE EXCEPTION 'Protected identity is outside ordinary restriction governance';
        END IF;
        IF NEW.parent_id IS NOT NULL AND NOT EXISTS (
            SELECT FROM authorization_restrictions p WHERE p.id=NEW.parent_id AND p.kind='deny'
              AND (p.subject_id,p.permission_id,p.governor_id,p.context_id,p.anchor_id)
                 =(NEW.subject_id,NEW.permission_id,NEW.governor_id,NEW.context_id,NEW.anchor_id)
        ) THEN RAISE EXCEPTION 'Exception requires the exact parent'; END IF;
    ELSE
        IF EXISTS (SELECT FROM protected_root_identity WHERE account_id IN (NEW.issuer_id,NEW.recipient_id)) THEN
            RAISE EXCEPTION 'Protected identity does not participate in ordinary delegation';
        END IF;
    END IF;
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Operational source evidence requires governed recovery.');
    }
};
