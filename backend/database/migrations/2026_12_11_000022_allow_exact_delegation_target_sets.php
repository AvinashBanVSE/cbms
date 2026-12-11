<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE authorization_delegations ADD COLUMN targets jsonb;
ALTER TABLE authorization_delegations DISABLE TRIGGER authorization_delegation_revision;
UPDATE authorization_delegations SET targets=jsonb_build_array(target_id::text);
ALTER TABLE authorization_delegations ENABLE TRIGGER authorization_delegation_revision;
ALTER TABLE authorization_delegations ALTER COLUMN targets SET NOT NULL;
ALTER TABLE authorization_delegations ADD CHECK (jsonb_typeof(targets)='array' AND jsonb_array_length(targets)>0);

CREATE OR REPLACE FUNCTION cbms_authority_scope_review_for(subject uuid, working uuid, target uuid, all_children boolean) RETURNS void LANGUAGE plpgsql AS $$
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
        SELECT d.id,t.value::uuid,'scope' FROM authorization_delegations d
        CROSS JOIN LATERAL jsonb_array_elements_text(d.targets) t
        WHERE d.state IN ('Scheduled','Active','Suspended')
          AND ((d.issuer_id=subject AND d.issuer_context_id IN (working,target))
            OR (d.recipient_id=subject AND d.recipient_context_id IN (working,target)))
          AND (t.value=target::text OR (all_children AND EXISTS (
                SELECT FROM business_entities b WHERE b.id::text=t.value AND b.parent_organization_id=working)))
    ON CONFLICT DO NOTHING;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_account_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.state IS NOT DISTINCT FROM OLD.state OR NEW.state NOT IN ('Locked','Suspended','Deactivated','Terminated') THEN
        RETURN NEW;
    END IF;
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT id,id,'account' FROM authorization_restrictions
        WHERE kind='exception' AND subject_id=NEW.id AND state IN ('Scheduled','Active','Suspended')
        UNION ALL SELECT id,id,'account' FROM authorization_delegations
        WHERE NEW.state IN ('Locked','Suspended','Terminated') AND NEW.id IN (issuer_id,recipient_id)
          AND state IN ('Scheduled','Active','Suspended')
    ON CONFLICT DO NOTHING;
    RETURN NEW;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_source_withdrawal() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL THEN RETURN NULL; END IF;
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.id,'independent-source' FROM authorization_delegations d
        WHERE d.state IN ('Scheduled','Active','Suspended') AND
            (NEW.id IN (d.operation_source_id,d.delegation_source_id)
             OR EXISTS (SELECT FROM authorization_delegation_ceilings c WHERE c.delegation_id=d.id AND c.grant_source_id=NEW.id))
    ON CONFLICT DO NOTHING;
    RETURN NULL;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_role_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.id,'independent-source'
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

CREATE OR REPLACE FUNCTION cbms_authority_eligibility_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR (OLD.enabled AND (NOT NEW.enabled OR OLD.max_seconds > NEW.max_seconds
        OR NOT NEW.managed_permissions @> OLD.managed_permissions)) THEN
        INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
            SELECT id,id,'eligibility' FROM authorization_delegations
            WHERE operation_permission_id = OLD.permission_id AND kind = OLD.kind
              AND state IN ('Scheduled','Active','Suspended')
        ON CONFLICT DO NOTHING;
    END IF;
    RETURN NULL;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Delegation scope evidence requires governed recovery.');
    }
};
