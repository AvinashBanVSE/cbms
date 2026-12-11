<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_authority_source_withdrawal() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL THEN RETURN NULL; END IF;
    INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
        SELECT d.id,d.id,'independent-source' FROM authorization_delegations d
        WHERE d.state IN ('Scheduled','Active','Suspended') AND NEW.id IN (d.operation_source_id,d.delegation_source_id)
        UNION ALL
        SELECT d.id,d.id,'managed:'||c.managed_permission_id::text
        FROM authorization_delegations d JOIN authorization_delegation_ceilings c ON c.delegation_id=d.id
        WHERE d.state IN ('Scheduled','Active','Suspended') AND c.grant_source_id=NEW.id
    ON CONFLICT DO NOTHING;
    RETURN NULL;
END $$;

CREATE OR REPLACE FUNCTION cbms_authority_eligibility_review() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR (OLD.enabled AND (NOT NEW.enabled OR OLD.max_seconds > NEW.max_seconds)) THEN
        INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
            SELECT id,id,'eligibility' FROM authorization_delegations
            WHERE operation_permission_id=OLD.permission_id AND kind=OLD.kind
              AND state IN ('Scheduled','Active','Suspended')
        ON CONFLICT DO NOTHING;
    ELSIF OLD.enabled AND NOT NEW.managed_permissions @> OLD.managed_permissions THEN
        INSERT INTO authorization_restoration_blocks(authority_id,target_id,reason)
            SELECT d.id,d.id,'managed:'||c.managed_permission_id::text
            FROM authorization_delegations d JOIN authorization_delegation_ceilings c ON c.delegation_id=d.id
            WHERE d.operation_permission_id=OLD.permission_id AND d.kind=OLD.kind
              AND d.state IN ('Scheduled','Active','Suspended')
              AND OLD.managed_permissions ? c.managed_permission_id::text
              AND NOT NEW.managed_permissions ? c.managed_permission_id::text
        ON CONFLICT DO NOTHING;
    END IF;
    RETURN NULL;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Affected authority evidence requires governed recovery.');
    }
};
