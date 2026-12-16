<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_authorization_membership_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE owning authorization_roles%ROWTYPE;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (OLD.ended_at IS NOT NULL
        OR NEW.ended_at IS NULL OR (NEW.id, NEW.role_id, NEW.account_id, NEW.created_at, NEW.initial_attempt_id)
            IS DISTINCT FROM (OLD.id, OLD.role_id, OLD.account_id, OLD.created_at, OLD.initial_attempt_id))) THEN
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
    IF TG_OP = 'INSERT' AND NEW.initial_attempt_id IS NOT NULL AND NOT EXISTS (
        SELECT FROM execution_attempts attempt
        JOIN business_entities business ON business.id = owning.owner_id AND business.kind = owning.owner_kind
        JOIN authorization_role_versions definition ON definition.role_id = owning.id AND definition.version = 1
        JOIN authorization_initial_profiles profile ON profile.entity_kind = business.kind AND profile.template_id = definition.template_id
        JOIN authorization_templates template ON template.id = profile.template_id AND template.version = definition.template_version
        JOIN authorization_template_versions snapshot ON snapshot.template_id = template.id AND snapshot.version = template.version
        WHERE attempt.id = NEW.initial_attempt_id AND attempt.owner = 'business-identity' AND attempt.status = 'pending'
          AND attempt.operation = CASE business.kind WHEN 'provider' THEN 'sub_portals.provision'
            WHEN 'organization' THEN 'organizations.provision' WHEN 'distributor' THEN 'distributors.provision'
            WHEN 'shop' THEN 'shops.provision' END
          AND attempt.request_binding IS NOT NULL AND business.state = 'Draft' AND business.version = 1
          AND owning.version = 1 AND template.archived_at IS NULL AND template.kind = 'global'
          AND (definition.permission_ids = snapshot.permission_ids OR (
              business.kind IN ('distributor','shop') AND definition.permission_ids <@ snapshot.permission_ids
              AND definition.permission_ids = (SELECT jsonb_build_array(id::text) FROM authorization_permissions WHERE operation_key = 'unit_identity.view')
          ))
          AND NOT EXISTS (SELECT FROM authorization_role_assignments previous
              JOIN authorization_roles prior ON prior.id = previous.role_id WHERE prior.owner_id = owning.owner_id)
        FOR UPDATE OF business, attempt
    ) THEN
        RAISE EXCEPTION 'Initial assignment requires exact provisioning and profile';
    END IF;
    IF TG_OP = 'INSERT' AND (NEW.ended_at IS NOT NULL OR owning.state <> 'Active'
        OR NOT EXISTS (SELECT FROM user_masters WHERE id = NEW.account_id AND (state = 'Active' AND (NEW.initial_attempt_id IS NULL OR owning.owner_kind IN ('distributor','shop'))
            OR (NEW.initial_attempt_id IS NOT NULL AND state = 'Pending Verification')) FOR UPDATE)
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

CREATE OR REPLACE FUNCTION cbms_initial_assignment_commit() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT FROM execution_attempts attempt
        JOIN mandatory_audit audit ON audit.attempt_id = attempt.id AND audit.event = attempt.operation
        JOIN authorization_roles role ON role.id = NEW.role_id AND role.owner_id::text = attempt.outcome_key
        JOIN authorization_role_versions definition ON definition.role_id = role.id AND definition.version = 1
        JOIN business_entities target ON target.id = role.owner_id
        JOIN authorization_template_versions snapshot ON snapshot.template_id = definition.template_id
            AND snapshot.version = definition.template_version
        JOIN authorization_role_assignments membership ON membership.id = NEW.id AND membership.ended_at IS NULL
        JOIN authorization_scope_mappings scope ON scope.id::text = audit.facts->>'scope'
            AND scope.account_id = NEW.account_id AND scope.context_id = role.owner_id AND scope.target_id = role.owner_id
        WHERE attempt.id = NEW.initial_attempt_id AND attempt.status = 'committed'
            AND role.state = 'Active' AND role.version = 1
            AND definition.template_id::text = audit.facts->>'profile'
            AND definition.template_version::text = audit.facts->>'profile_version'
            AND (role.owner_kind NOT IN ('distributor','shop') OR (
                target.parent_organization_id::text = audit.facts->>'parent'
                AND EXISTS (SELECT FROM user_business_associations association WHERE association.unit_id = role.owner_id
                    AND association.user_id = NEW.account_id AND association.ended_at IS NULL AND association.suspended_at IS NULL)
            ))
            AND CASE WHEN role.owner_kind IN ('distributor','shop') AND audit.facts->'local_management' = 'false'::jsonb THEN
                definition.permission_ids = (SELECT jsonb_build_array(id::text) FROM authorization_permissions WHERE operation_key = 'unit_identity.view')
                AND audit.facts->'management_grants' = '[]'::jsonb
                AND NOT EXISTS (SELECT FROM authorization_direct_grants g WHERE g.context_id = role.owner_id AND g.ended_at IS NULL)
            ELSE
                definition.permission_ids = snapshot.permission_ids
                AND (role.owner_kind NOT IN ('distributor','shop') OR (
                    audit.facts->'local_management' = 'true'::jsonb AND attempt.context_key = target.parent_organization_id::text
                    AND EXISTS (SELECT FROM customer_account_bindings binding WHERE binding.organization_id = target.parent_organization_id
                        AND binding.user_id::text = audit.actor_key)
                ))
                AND NOT EXISTS (
                    SELECT FROM jsonb_array_elements_text(definition.permission_ids) permission(id)
                    WHERE NOT EXISTS (
                        SELECT FROM authorization_direct_grants g WHERE g.context_id = role.owner_id
                          AND g.account_id = NEW.account_id AND g.capability = 'manage' AND g.ended_at IS NULL
                          AND g.permission_id::text = permission.id AND (audit.facts->'management_grants') ? g.id::text
                    )
                )
            END
            AND audit.facts->>'assignment' = NEW.id::text AND audit.facts->>'account' = NEW.account_id::text
            AND audit.facts->>'role' = NEW.role_id::text AND NOT scope.excluded AND scope.ended_at IS NULL
            AND ((role.owner_kind = 'organization' AND scope.selector = 'Dynamic' AND scope.initial_assignment_id = NEW.id)
                OR (role.owner_kind <> 'organization' AND scope.selector = 'Self'))
    ) THEN
        RAISE EXCEPTION 'Missing committed initial authority evidence';
    END IF;
    RETURN NULL;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Initial authority history requires governed recovery.');
    }
};
