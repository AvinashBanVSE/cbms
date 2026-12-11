<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_authorization_lifecycle_freeze() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE snapshot jsonb;
BEGIN
    IF TG_TABLE_NAME = 'authorization_roles' THEN
        IF TG_OP = 'INSERT' THEN
            IF NEW.state <> 'Active' OR NEW.version <> 1 THEN RAISE EXCEPTION 'Invalid initial Role lifecycle'; END IF;
            RETURN NEW;
        END IF;
        IF NEW.state = OLD.state THEN RETURN NEW; END IF;
        SELECT permission_ids INTO STRICT snapshot FROM authorization_role_versions
            WHERE role_id = OLD.id AND version = OLD.version;
    ELSE
        IF NEW.archived_at IS NULL THEN RETURN NEW; END IF;
        SELECT permission_ids INTO STRICT snapshot FROM authorization_template_versions
            WHERE template_id = OLD.id AND version = OLD.version;
    END IF;
    PERFORM id FROM authorization_permissions WHERE snapshot ? id::text ORDER BY id FOR SHARE;
    IF EXISTS (SELECT FROM authorization_permissions WHERE snapshot ? id::text AND NOT active) THEN
        RAISE EXCEPTION 'Authorization lifecycle is frozen';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_role_freeze BEFORE INSERT OR UPDATE ON authorization_roles
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_lifecycle_freeze();
CREATE TRIGGER authorization_template_freeze BEFORE UPDATE ON authorization_templates
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_lifecycle_freeze();

CREATE FUNCTION cbms_authorization_assignment_assignability() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF EXISTS (SELECT FROM authorization_permissions p
        JOIN authorization_roles r ON r.id = NEW.role_id
        JOIN authorization_role_versions v ON v.role_id = r.id AND v.version = r.version
        WHERE v.permission_ids ? p.id::text AND NOT p.assignable) THEN
        RAISE EXCEPTION 'Role assignment contains nonassignable Permission';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_role_new_grant BEFORE INSERT ON authorization_role_assignments
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_assignment_assignability();

CREATE FUNCTION cbms_authorization_profile_kind() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (SELECT FROM authorization_templates WHERE id = NEW.template_id AND kind = 'global'
        AND eligible_kind = NEW.entity_kind AND archived_at IS NULL AND version = 1) THEN
        RAISE EXCEPTION 'Initial profile must be the applicable Global Default Template';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_initial_profile_kind BEFORE INSERT ON authorization_initial_profiles
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_profile_kind();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Authorization history must not be discarded.');
    }
};
