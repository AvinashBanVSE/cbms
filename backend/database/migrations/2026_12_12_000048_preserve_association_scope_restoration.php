<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Historical suspend/revoke events remain review-required because their prior Scope effect
-- cannot be reconstructed. The flag describes the required safeguard, not a fabricated fact.
ALTER TABLE user_business_association_history ADD COLUMN scope_review_required boolean;
UPDATE user_business_association_history
SET scope_review_required = action IN ('suspend', 'revoke');
ALTER TABLE user_business_association_history ALTER COLUMN scope_review_required SET NOT NULL;
ALTER TABLE user_business_association_history ADD CONSTRAINT association_scope_review_action
    CHECK (NOT scope_review_required OR action IN ('suspend', 'revoke'));

CREATE TABLE clearance_association_restoration_reviews (
    grant_id uuid NOT NULL REFERENCES sensitive_clearance_grants(id),
    grant_version bigint NOT NULL CHECK (grant_version > 0),
    association_id uuid NOT NULL,
    association_version bigint NOT NULL,
    reviewer_id uuid NOT NULL REFERENCES user_masters(id),
    reason text NOT NULL CHECK (length(btrim(reason)) > 0),
    reviewed_at timestamptz(6) NOT NULL,
    PRIMARY KEY (grant_id, grant_version, association_id, association_version),
    FOREIGN KEY (association_id, association_version) REFERENCES user_business_association_history(association_id, version)
);
ALTER TABLE clearance_association_restoration_reviews ENABLE ROW LEVEL SECURITY;
CREATE TRIGGER clearance_association_review_immutable BEFORE UPDATE OR DELETE ON clearance_association_restoration_reviews
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();

-- A traced initial Role assignment identifies Dynamic Scope provenance. Its lifecycle
-- does not change the independent Scope Mapping, as in AuthorityScope.
CREATE OR REPLACE FUNCTION cbms_capture_clearance_scope_loss() RETURNS trigger LANGUAGE plpgsql AS $$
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
          AND assignment.account_id = NEW.account_id
          AND role.owner_kind = 'organization' AND role.owner_id = NEW.context_id
          AND profile.entity_kind = 'organization'
          AND (target.id = NEW.context_id OR EXISTS (
              SELECT 1 FROM business_entities AS child
              WHERE child.id = target.id AND child.parent_organization_id = NEW.context_id AND child.state = 'Active'
          ))
    );
    RETURN NULL;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance association review evidence must be preserved.');
    }
};
