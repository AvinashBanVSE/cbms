<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE authorization_initial_profiles (
    entity_kind text PRIMARY KEY CHECK (entity_kind IN ('provider','organization','distributor','shop')),
    template_id uuid NOT NULL UNIQUE REFERENCES authorization_templates(id)
);
ALTER TABLE authorization_initial_profiles ENABLE ROW LEVEL SECURITY;
CREATE TRIGGER authorization_initial_profiles_fixed BEFORE UPDATE OR DELETE ON authorization_initial_profiles
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_preserved();

CREATE FUNCTION cbms_authorization_snapshot_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE entity_kind text; baseline jsonb; current_version integer;
BEGIN
    IF TG_TABLE_NAME = 'authorization_role_versions' THEN
        SELECT owner_kind, version INTO STRICT entity_kind, current_version
            FROM authorization_roles WHERE id = NEW.role_id FOR UPDATE;
        SELECT permission_ids INTO baseline FROM authorization_role_versions
            WHERE role_id = NEW.role_id AND version = current_version;
    ELSE
        SELECT eligible_kind, version INTO STRICT entity_kind, current_version
            FROM authorization_templates WHERE id = NEW.template_id FOR UPDATE;
        SELECT permission_ids INTO baseline FROM authorization_template_versions
            WHERE template_id = NEW.template_id AND version = current_version;
    END IF;
    IF (baseline IS NULL AND (NEW.version <> 1 OR current_version <> 1))
        OR (baseline IS NOT NULL AND NEW.version <> current_version + 1) THEN
        RAISE EXCEPTION 'Authorization snapshot version is stale';
    END IF;
    baseline := coalesce(baseline, '[]'::jsonb);
    PERFORM id FROM authorization_permissions p
        WHERE NEW.permission_ids ? p.id::text OR baseline ? p.id::text ORDER BY id FOR SHARE;
    IF (SELECT count(DISTINCT p.id) FROM authorization_permissions p
        WHERE NEW.permission_ids ? p.id::text AND p.applicability ? entity_kind)
        <> jsonb_array_length(NEW.permission_ids)
        OR EXISTS (SELECT FROM authorization_permissions p
            WHERE (NEW.permission_ids ? p.id::text AND NOT baseline ? p.id::text AND (NOT p.active OR NOT p.assignable))
               OR (baseline ? p.id::text AND NOT NEW.permission_ids ? p.id::text AND NOT p.active)) THEN
        RAISE EXCEPTION 'Authorization permission snapshot is ineligible';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_role_snapshot BEFORE INSERT ON authorization_role_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_snapshot_guard();
CREATE TRIGGER authorization_template_snapshot BEFORE INSERT ON authorization_template_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_snapshot_guard();

CREATE FUNCTION cbms_authorization_template_choice_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT cbms_authorization_owner_exists(NEW.owner_kind, NEW.owner_id) OR NOT EXISTS (
        SELECT FROM authorization_templates source JOIN authorization_templates choice ON choice.id = NEW.selected_template_id
        WHERE source.id = NEW.global_template_id AND source.kind = 'global' AND source.eligible_kind = NEW.owner_kind
          AND source.archived_at IS NULL AND choice.archived_at IS NULL
          AND (source.id = choice.id OR (choice.kind = 'override' AND choice.source_id = source.id
            AND choice.owner_kind = NEW.owner_kind AND choice.owner_id = NEW.owner_id))
    ) THEN
        RAISE EXCEPTION 'Authorization template choice unavailable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_template_choice_guard BEFORE INSERT OR UPDATE ON authorization_template_choices
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_template_choice_guard();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Authorization history must not be discarded.');
    }
};
