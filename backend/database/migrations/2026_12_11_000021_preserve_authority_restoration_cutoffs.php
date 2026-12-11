<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_authority_source_withdrawal() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE source uuid;
BEGIN
    IF OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL THEN RETURN NULL; END IF;
    source := NEW.id;
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.target_id,'independent-source' FROM authorization_delegations d
        WHERE d.state IN ('Scheduled','Active','Suspended') AND
            (source IN (d.operation_source_id,d.delegation_source_id)
             OR EXISTS (SELECT FROM authorization_delegation_ceilings c WHERE c.delegation_id=d.id AND c.grant_source_id=source))
    ON CONFLICT DO NOTHING;
    RETURN NULL;
END $$;
CREATE TRIGGER authorization_review_assignment AFTER UPDATE OF ended_at ON authorization_role_assignments
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_source_withdrawal();
CREATE TRIGGER authorization_review_direct AFTER UPDATE OF ended_at ON authorization_direct_grants
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_source_withdrawal();

CREATE FUNCTION cbms_authority_role_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.target_id,'independent-source'
        FROM authorization_delegations d
        JOIN authorization_role_assignments a ON a.id IN (d.operation_source_id,d.delegation_source_id)
        WHERE a.role_id=NEW.role_id AND a.ended_at IS NULL AND d.state IN ('Scheduled','Active','Suspended')
          AND (NEW.state <> 'Active' OR NOT (
              NEW.permission_ids ? (CASE WHEN a.id=d.operation_source_id THEN d.operation_permission_id
                  ELSE (SELECT id FROM authorization_permissions WHERE operation_key='delegations.issue') END)::text
          ))
    ON CONFLICT DO NOTHING;
    RETURN NULL;
END $$;
CREATE TRIGGER authorization_review_role_version AFTER INSERT ON authorization_role_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_role_review();

CREATE FUNCTION cbms_authority_scope_review() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE target uuid;
DECLARE working uuid;
DECLARE all_children boolean := false;
BEGIN
    IF TG_TABLE_NAME = 'authorization_scope_mappings' THEN
        IF (TG_OP='INSERT' AND NOT NEW.excluded) OR
           (TG_OP='UPDATE' AND (OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL)) THEN RETURN NULL; END IF;
        target := NEW.target_id;
        working := NEW.context_id;
        all_children := NEW.selector = 'Dynamic';
    ELSE
        IF OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL THEN RETURN NULL; END IF;
        target := NEW.unit_id;
        working := (SELECT parent_organization_id FROM business_entities WHERE id=target);
    END IF;
    IF TG_TABLE_NAME = 'authorization_scope_mappings' THEN
        PERFORM cbms_authority_scope_review_for(NEW.account_id,working,target,all_children);
    ELSE
        PERFORM cbms_authority_scope_review_for(NEW.user_id,working,target,false);
    END IF;
    RETURN NULL;
END $$;

CREATE FUNCTION cbms_authority_scope_review_for(subject uuid, working uuid, target uuid, all_children boolean) RETURNS void LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT r.id,t.value::uuid,'scope' FROM authorization_restrictions r
        CROSS JOIN LATERAL jsonb_array_elements_text(r.targets) t
        WHERE r.kind='exception' AND r.subject_id=subject AND r.context_id IN (working,target)
          AND r.state IN ('Scheduled','Active','Suspended')
          AND ((r.record_family IS NOT NULL AND r.anchor_id=target)
            OR (r.record_family IS NULL AND (t.value=target::text
                OR (all_children AND EXISTS (SELECT FROM business_entities b
                    WHERE b.id::text=t.value AND b.parent_organization_id=working)))))
        UNION ALL
        SELECT d.id,d.target_id,'scope' FROM authorization_delegations d
        WHERE d.state IN ('Scheduled','Active','Suspended')
          AND ((d.issuer_id=subject AND d.issuer_context_id IN (working,target))
            OR (d.recipient_id=subject AND d.recipient_context_id IN (working,target)))
          AND (d.target_id=target OR (all_children AND EXISTS (
                SELECT FROM business_entities b WHERE b.id=d.target_id AND b.parent_organization_id=working)))
    ON CONFLICT DO NOTHING;
END $$;
CREATE TRIGGER authorization_review_scopes AFTER INSERT OR UPDATE ON authorization_scope_mappings
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_scope_review();
CREATE TRIGGER authorization_review_unit AFTER UPDATE OF ended_at ON user_business_associations
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_scope_review();

CREATE FUNCTION cbms_authority_terminal_event() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE authority record;
DECLARE cutoff timestamptz;
BEGIN
    IF NEW.state IS NOT DISTINCT FROM OLD.state THEN RETURN NULL; END IF;
    IF TG_TABLE_NAME = 'user_masters' THEN
        IF NEW.state <> 'Terminated' THEN RETURN NULL; END IF;
        cutoff := NEW.lifecycle_at;
    ELSE
        IF NEW.state <> 'Closed' THEN RETURN NULL; END IF;
        cutoff := NEW.lifecycle_effective_at;
    END IF;
    FOR authority IN
        UPDATE authorization_restrictions
        SET state=CASE WHEN ends_at <= cutoff THEN 'Expired' ELSE 'Terminated' END, version=version+1
        WHERE state IN ('Scheduled','Active','Suspended') AND
            ((TG_TABLE_NAME='user_masters' AND subject_id=NEW.id)
            OR (TG_TABLE_NAME='business_entities' AND NEW.id IN (context_id,governor_id)))
        RETURNING *
    LOOP
        INSERT INTO authorization_authority_history VALUES
            (authority.id,authority.version,NULL,'dependency-terminal','Essential account or governing context ended',to_jsonb(authority),cutoff);
    END LOOP;
    FOR authority IN
        UPDATE authorization_delegations
        SET state=CASE WHEN ends_at <= cutoff THEN 'Expired' ELSE 'Terminated' END, version=version+1
        WHERE state IN ('Scheduled','Active','Suspended') AND
            ((TG_TABLE_NAME='user_masters' AND NEW.id IN (issuer_id,recipient_id))
            OR (TG_TABLE_NAME='business_entities' AND NEW.id IN (issuer_context_id,recipient_context_id,target_id)))
        RETURNING *
    LOOP
        INSERT INTO authorization_authority_history VALUES
            (authority.id,authority.version,NULL,'dependency-terminal','Essential account or governing context ended',to_jsonb(authority),cutoff);
    END LOOP;
    RETURN NULL;
END $$;
CREATE TRIGGER authorization_terminal_account AFTER UPDATE OF state ON user_masters
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_terminal_event();
CREATE TRIGGER authorization_terminal_context AFTER UPDATE OF state ON business_entities
    FOR EACH ROW EXECUTE FUNCTION cbms_authority_terminal_event();
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Authority restoration evidence requires governed recovery.');
    }
};
