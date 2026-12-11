<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE authorization_categories (
    id uuid PRIMARY KEY,
    code text NOT NULL UNIQUE CHECK (code IN ('Normal', 'Sensitive'))
);
INSERT INTO authorization_categories VALUES
    ('019b0000-0000-7000-8000-000000000001', 'Normal'),
    ('019b0000-0000-7000-8000-000000000002', 'Sensitive');
CREATE TABLE authorization_resources (
    id uuid PRIMARY KEY,
    key text NOT NULL UNIQUE
);
CREATE TABLE authorization_actions (
    id uuid PRIMARY KEY,
    key text NOT NULL UNIQUE
);
CREATE TABLE authorization_permissions (
    id uuid PRIMARY KEY,
    resource_id uuid NOT NULL REFERENCES authorization_resources(id),
    action_id uuid NOT NULL REFERENCES authorization_actions(id),
    operation_key text NOT NULL UNIQUE,
    category_id uuid NOT NULL REFERENCES authorization_categories(id),
    applicability jsonb NOT NULL CHECK (jsonb_typeof(applicability) = 'array' AND jsonb_array_length(applicability) > 0),
    label text NOT NULL,
    active boolean NOT NULL DEFAULT true,
    assignable boolean NOT NULL DEFAULT true,
    UNIQUE(resource_id, action_id)
);
CREATE TABLE authorization_category_history (
    id uuid PRIMARY KEY,
    permission_id uuid NOT NULL REFERENCES authorization_permissions(id),
    previous_category_id uuid NOT NULL REFERENCES authorization_categories(id),
    current_category_id uuid NOT NULL REFERENCES authorization_categories(id),
    recorded_at timestamptz NOT NULL
);
CREATE TABLE authorization_templates (
    id uuid PRIMARY KEY,
    owner_kind text NOT NULL CHECK (owner_kind IN ('main','provider','organization','distributor','shop')),
    owner_id uuid NOT NULL,
    kind text NOT NULL CHECK (kind IN ('global','override','local')),
    eligible_kind text NOT NULL CHECK (eligible_kind IN ('main','provider','organization','distributor','shop')),
    source_id uuid REFERENCES authorization_templates(id),
    source_version integer,
    archived_at timestamptz,
    version integer NOT NULL CHECK (version > 0),
    CHECK ((kind = 'override') = (source_id IS NOT NULL AND source_version IS NOT NULL)),
    CHECK ((source_id IS NULL) = (source_version IS NULL)),
    CHECK ((kind = 'global' AND owner_kind = 'main') OR (kind <> 'global' AND owner_kind = eligible_kind))
);
CREATE TABLE authorization_template_versions (
    template_id uuid NOT NULL REFERENCES authorization_templates(id),
    version integer NOT NULL,
    name text NOT NULL CHECK (btrim(name) <> ''),
    description text NOT NULL,
    source_version integer,
    permission_ids jsonb NOT NULL CHECK (jsonb_typeof(permission_ids) = 'array'),
    recorded_at timestamptz NOT NULL,
    PRIMARY KEY (template_id, version)
);
ALTER TABLE authorization_templates ADD FOREIGN KEY (source_id, source_version)
    REFERENCES authorization_template_versions(template_id, version);
ALTER TABLE authorization_templates ADD FOREIGN KEY (id, version)
    REFERENCES authorization_template_versions(template_id, version) DEFERRABLE INITIALLY DEFERRED;
CREATE TABLE authorization_template_choices (
    owner_kind text NOT NULL,
    owner_id uuid NOT NULL,
    global_template_id uuid NOT NULL REFERENCES authorization_templates(id),
    selected_template_id uuid NOT NULL REFERENCES authorization_templates(id),
    PRIMARY KEY(owner_kind, owner_id, global_template_id)
);
CREATE TABLE authorization_roles (
    id uuid PRIMARY KEY,
    owner_kind text NOT NULL CHECK (owner_kind IN ('main','provider','organization','distributor','shop')),
    owner_id uuid NOT NULL,
    name text NOT NULL CHECK (btrim(name) <> '' AND btrim(name) = name),
    state text NOT NULL CHECK (state IN ('Active','Inactive','Archived')),
    version integer NOT NULL CHECK (version > 0)
);
CREATE UNIQUE INDEX authorization_role_live_name
    ON authorization_roles(owner_kind, owner_id, lower(name)) WHERE state <> 'Archived';
CREATE TABLE authorization_role_versions (
    role_id uuid NOT NULL REFERENCES authorization_roles(id),
    version integer NOT NULL,
    name text NOT NULL,
    description text NOT NULL,
    state text NOT NULL CHECK (state IN ('Active','Inactive','Archived')),
    template_id uuid,
    template_version integer,
    permission_ids jsonb NOT NULL CHECK (jsonb_typeof(permission_ids) = 'array'),
    recorded_at timestamptz NOT NULL,
    PRIMARY KEY(role_id, version),
    FOREIGN KEY(template_id, template_version) REFERENCES authorization_template_versions(template_id, version),
    CHECK ((template_id IS NULL) = (template_version IS NULL))
);
ALTER TABLE authorization_roles ADD FOREIGN KEY (id, version)
    REFERENCES authorization_role_versions(role_id, version) DEFERRABLE INITIALLY DEFERRED;
CREATE TABLE authorization_role_assignments (
    id uuid PRIMARY KEY,
    role_id uuid NOT NULL REFERENCES authorization_roles(id),
    account_id uuid NOT NULL REFERENCES user_masters(id),
    created_at timestamptz NOT NULL,
    ended_at timestamptz,
    CHECK (ended_at IS NULL OR ended_at >= created_at)
);
CREATE UNIQUE INDEX authorization_role_assignment_live
    ON authorization_role_assignments(role_id, account_id) WHERE ended_at IS NULL;
CREATE FUNCTION cbms_authorization_preserved() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Authorization history and identity are preserved';
END $$;
CREATE TRIGGER authorization_category_fixed BEFORE UPDATE OR DELETE ON authorization_categories
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();
CREATE TRIGGER authorization_resource_fixed BEFORE UPDATE OR DELETE ON authorization_resources
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();
CREATE TRIGGER authorization_action_fixed BEFORE UPDATE OR DELETE ON authorization_actions
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();
CREATE TRIGGER authorization_category_history_fixed BEFORE UPDATE OR DELETE ON authorization_category_history
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();
CREATE TRIGGER authorization_role_versions_fixed BEFORE UPDATE OR DELETE ON authorization_role_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();
CREATE TRIGGER authorization_template_versions_fixed BEFORE UPDATE OR DELETE ON authorization_template_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();

CREATE FUNCTION cbms_authorization_permission_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR (NEW.id, NEW.resource_id, NEW.action_id, NEW.operation_key, NEW.applicability)
        IS DISTINCT FROM (OLD.id, OLD.resource_id, OLD.action_id, OLD.operation_key, OLD.applicability) THEN
        RAISE EXCEPTION 'Permission registration identity is preserved';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_permission_guard BEFORE UPDATE OR DELETE ON authorization_permissions
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_permission_guard();

CREATE FUNCTION cbms_authorization_owner_exists(kind text, entity uuid) RETURNS boolean LANGUAGE sql STABLE AS $$
    SELECT (kind = 'main' AND EXISTS (SELECT FROM main_portal_identity WHERE id = entity))
        OR (kind <> 'main' AND EXISTS (SELECT FROM business_entities WHERE id = entity AND business_entities.kind = $1))
$$;
CREATE FUNCTION cbms_authorization_owner_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Authorization identity cannot be deleted'; END IF;
    IF NOT cbms_authorization_owner_exists(NEW.owner_kind, NEW.owner_id) THEN
        RAISE EXCEPTION 'Authorization owner is ineligible';
    END IF;
    IF TG_OP = 'UPDATE' AND (NEW.id, NEW.owner_kind, NEW.owner_id) IS DISTINCT FROM (OLD.id, OLD.owner_kind, OLD.owner_id) THEN
        RAISE EXCEPTION 'Authorization owner is immutable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_role_owner BEFORE INSERT OR UPDATE OR DELETE ON authorization_roles
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_owner_guard();
CREATE TRIGGER authorization_template_owner BEFORE INSERT OR UPDATE OR DELETE ON authorization_templates
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_owner_guard();

CREATE FUNCTION cbms_authorization_role_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF EXISTS (SELECT FROM protected_root_identity WHERE role_id = NEW.id) THEN
        RAISE EXCEPTION 'Protected role cannot enter ordinary governance';
    END IF;
    IF TG_OP = 'UPDATE' AND (OLD.state = 'Archived' OR NEW.version <> OLD.version + 1) THEN
        RAISE EXCEPTION 'Role version or lifecycle rejected';
    END IF;
    IF NEW.state = 'Archived' AND EXISTS (SELECT FROM authorization_role_assignments WHERE role_id = NEW.id AND ended_at IS NULL) THEN
        RAISE EXCEPTION 'Archive requires ended role assignments';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_role_lifecycle BEFORE INSERT OR UPDATE ON authorization_roles
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_role_guard();

CREATE FUNCTION cbms_authorization_template_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND (OLD.archived_at IS NOT NULL
        OR (NEW.kind, NEW.eligible_kind, NEW.source_id) IS DISTINCT FROM (OLD.kind, OLD.eligible_kind, OLD.source_id)
        OR (NEW.version <> OLD.version + 1 AND NOT (NEW.version = OLD.version AND NEW.archived_at IS NOT NULL))) THEN
        RAISE EXCEPTION 'Template provenance or lifecycle rejected';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_template_lifecycle BEFORE UPDATE ON authorization_templates
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_template_guard();

CREATE FUNCTION cbms_authorization_membership_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE owning authorization_roles%ROWTYPE;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (OLD.ended_at IS NOT NULL
        OR NEW.ended_at IS NULL OR (NEW.id, NEW.role_id, NEW.account_id, NEW.created_at)
            IS DISTINCT FROM (OLD.id, OLD.role_id, OLD.account_id, OLD.created_at))) THEN
        RAISE EXCEPTION 'Assignment history is preserved';
    END IF;
    IF EXISTS (SELECT FROM protected_root_identity WHERE role_id = NEW.role_id OR assignment_id = NEW.id) THEN
        RAISE EXCEPTION 'Protected role or assignment cannot enter ordinary governance';
    END IF;
    SELECT * INTO owning FROM authorization_roles WHERE id = NEW.role_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'Role assignment requires an exact role'; END IF;
    PERFORM id FROM authorization_permissions
        WHERE id::text IN (SELECT jsonb_array_elements_text(permission_ids)
                           FROM authorization_role_versions WHERE role_id = owning.id AND version = owning.version)
        ORDER BY id FOR SHARE;
    IF EXISTS (SELECT FROM authorization_permissions WHERE NOT active
        AND id::text IN (SELECT jsonb_array_elements_text(permission_ids)
                         FROM authorization_role_versions WHERE role_id = owning.id AND version = owning.version)) THEN
        RAISE EXCEPTION 'Role assignment is frozen';
    END IF;
    IF TG_OP = 'INSERT' AND (NEW.ended_at IS NOT NULL OR owning.state <> 'Active'
        OR NOT EXISTS (SELECT FROM user_masters WHERE id = NEW.account_id AND state = 'Active' FOR UPDATE)
        OR NOT (
        (owning.owner_kind = 'main' AND EXISTS (SELECT FROM main_account_bindings WHERE user_id = NEW.account_id AND portal_id = owning.owner_id))
        OR (owning.owner_kind = 'provider' AND EXISTS (SELECT FROM provider_account_bindings WHERE user_id = NEW.account_id AND provider_id = owning.owner_id))
        OR (owning.owner_kind = 'organization' AND EXISTS (SELECT FROM customer_account_bindings WHERE user_id = NEW.account_id AND organization_id = owning.owner_id))
        OR (owning.owner_kind IN ('distributor','shop') AND EXISTS (
            SELECT FROM user_business_associations a JOIN business_entities b ON b.id = a.unit_id
            JOIN customer_account_bindings c ON c.user_id = a.user_id AND c.organization_id = b.parent_organization_id
            WHERE a.user_id = NEW.account_id AND a.unit_id = owning.owner_id AND a.ended_at IS NULL))
        )) THEN
        RAISE EXCEPTION 'Assignment requires an eligible exact account and owner';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_role_membership BEFORE INSERT OR UPDATE OR DELETE ON authorization_role_assignments
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_membership_guard();

CREATE FUNCTION cbms_authorization_no_root_collision() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF EXISTS (SELECT FROM authorization_roles WHERE id = NEW.role_id)
       OR EXISTS (SELECT FROM authorization_role_assignments WHERE id = NEW.assignment_id) THEN
        RAISE EXCEPTION 'Protected identity collides with ordinary governance';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_root_collision BEFORE INSERT ON protected_root_identity
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_no_root_collision();
SQL);
        foreach (['categories', 'resources', 'actions', 'permissions', 'category_history', 'templates', 'template_versions', 'template_choices', 'roles', 'role_versions', 'role_assignments'] as $table) {
            DB::statement("ALTER TABLE authorization_{$table} ENABLE ROW LEVEL SECURITY");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Authorization history must not be discarded.');
    }
};
