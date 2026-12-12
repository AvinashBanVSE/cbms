<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE clearance_scope_losses (
    scope_id uuid NOT NULL REFERENCES authorization_scope_mappings(id),
    target_id uuid NOT NULL,
    recorded_at timestamptz NOT NULL,
    PRIMARY KEY (scope_id, target_id)
);
ALTER TABLE clearance_scope_losses ENABLE ROW LEVEL SECURITY;
CREATE TRIGGER clearance_scope_loss_immutable BEFORE UPDATE OR DELETE ON clearance_scope_losses
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();

-- Existing historical scopes have no observed decision. Preserve exclusions and last known
-- fixed-scope loss, avoiding a fabricated loss where a contemporaneous source remained effective.
INSERT INTO clearance_scope_losses (scope_id, target_id, recorded_at)
SELECT scope.id, scope.target_id, CASE WHEN scope.excluded THEN scope.created_at ELSE scope.ended_at END
FROM authorization_scope_mappings AS scope
WHERE scope.excluded OR (scope.ended_at IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM authorization_scope_mappings AS peer
    WHERE peer.account_id = scope.account_id AND peer.context_id = scope.context_id
      AND peer.target_id = scope.target_id AND peer.id <> scope.id AND NOT peer.excluded
      AND peer.created_at < scope.ended_at AND (peer.ended_at IS NULL OR peer.ended_at > scope.ended_at)
));

CREATE FUNCTION cbms_capture_clearance_scope_loss() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.excluded THEN
            INSERT INTO clearance_scope_losses (scope_id, target_id, recorded_at)
            VALUES (NEW.id, NEW.target_id, clock_timestamp());
        END IF;
        RETURN NULL;
    END IF;
    IF NEW.excluded OR OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL THEN
        RETURN NULL;
    END IF;

    INSERT INTO clearance_scope_losses (scope_id, target_id, recorded_at)
    SELECT NEW.id, target.id, clock_timestamp()
    FROM (
        SELECT NEW.target_id AS id
        UNION
        SELECT child.id FROM business_entities AS child
        WHERE NEW.selector = 'Dynamic' AND child.parent_organization_id = NEW.context_id AND child.state = 'Active'
          AND EXISTS (
              SELECT 1 FROM user_business_associations AS association
              WHERE association.user_id = NEW.account_id AND association.unit_id = child.id
                AND association.ended_at IS NULL AND association.suspended_at IS NULL
          )
    ) AS target
    WHERE NOT EXISTS (
        SELECT 1 FROM authorization_scope_mappings AS peer
        WHERE peer.account_id = NEW.account_id AND peer.context_id = NEW.context_id
          AND peer.target_id = target.id AND peer.ended_at IS NULL AND NOT peer.excluded
          AND peer.selector IN ('Self', 'Selected', 'Snapshot')
    ) AND NOT EXISTS (
        SELECT 1 FROM authorization_scope_mappings AS peer
        JOIN authorization_role_assignments AS assignment ON assignment.id = peer.initial_assignment_id
        JOIN authorization_roles AS role ON role.id = assignment.role_id
        JOIN authorization_role_versions AS initial ON initial.role_id = role.id AND initial.version = 1
        JOIN authorization_initial_profiles AS profile ON profile.template_id = initial.template_id
        WHERE peer.account_id = NEW.account_id AND peer.context_id = NEW.context_id
          AND peer.selector = 'Dynamic' AND peer.ended_at IS NULL
          AND assignment.account_id = NEW.account_id AND assignment.ended_at IS NULL
          AND role.owner_kind = 'organization' AND role.owner_id = NEW.context_id AND role.state = 'Active'
          AND profile.entity_kind = 'organization'
          AND (target.id = NEW.context_id OR EXISTS (
              SELECT 1 FROM business_entities AS child
              WHERE child.id = target.id AND child.parent_organization_id = NEW.context_id AND child.state = 'Active'
          ))
    );
    RETURN NULL;
END $$;
CREATE TRIGGER capture_clearance_scope_loss AFTER INSERT OR UPDATE ON authorization_scope_mappings
    FOR EACH ROW EXECUTE FUNCTION cbms_capture_clearance_scope_loss();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance scope loss evidence must be preserved.');
    }
};
