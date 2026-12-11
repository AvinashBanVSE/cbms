<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE user_business_associations ADD COLUMN version bigint NOT NULL DEFAULT 1 CHECK (version > 0);
ALTER TABLE user_business_associations ADD COLUMN suspended_at timestamptz(6)
    CHECK (suspended_at IS NULL OR (suspended_at >= created_at AND (ended_at IS NULL OR suspended_at <= ended_at)));

CREATE TABLE user_business_association_history (
    association_id uuid NOT NULL REFERENCES user_business_associations(id),
    version bigint NOT NULL CHECK (version > 0),
    action varchar(16) NOT NULL CHECK (action IN ('establish', 'suspend', 'activate', 'revoke')),
    actor_id uuid NOT NULL REFERENCES user_masters(id),
    actor_context_id uuid NOT NULL,
    reason varchar(500) NOT NULL CHECK (length(btrim(reason)) > 0),
    recorded_at timestamptz(6) NOT NULL,
    PRIMARY KEY (association_id, version)
);
ALTER TABLE user_business_association_history ENABLE ROW LEVEL SECURITY;
CREATE TRIGGER unit_association_history_immutable BEFORE UPDATE OR DELETE ON user_business_association_history
    FOR EACH ROW EXECUTE FUNCTION cbms_account_history_preserved();

CREATE OR REPLACE FUNCTION cbms_unit_association_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE parent uuid; account_state text;
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Association identity and history are preserved';
    ELSIF TG_OP = 'INSERT' THEN
        IF NEW.version <> 1 OR NEW.ended_at IS NOT NULL OR NEW.suspended_at IS NOT NULL THEN
            RAISE EXCEPTION 'Invalid initial association';
        END IF;
    ELSE
        IF NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.unit_id IS DISTINCT FROM OLD.unit_id OR
           NEW.id IS DISTINCT FROM OLD.id OR NEW.created_at IS DISTINCT FROM OLD.created_at OR
           NEW.version IS DISTINCT FROM OLD.version OR OLD.ended_at IS NOT NULL OR
           ((NEW.ended_at IS DISTINCT FROM OLD.ended_at) = (NEW.suspended_at IS DISTINCT FROM OLD.suspended_at)) OR
           (NEW.suspended_at IS NOT NULL AND OLD.suspended_at IS NOT NULL
            AND NEW.suspended_at IS DISTINCT FROM OLD.suspended_at) THEN
            RAISE EXCEPTION 'Invalid association transition';
        END IF;
        NEW.version := OLD.version + 1;
    END IF;
    SELECT parent_organization_id INTO parent FROM business_entities
        WHERE id = NEW.unit_id AND kind IN ('distributor','shop');
    SELECT state INTO account_state FROM user_masters WHERE id = NEW.user_id FOR UPDATE;
    IF parent IS NULL OR (account_state = 'Terminated' AND NEW.ended_at IS NULL) OR NOT EXISTS (
        SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.user_id AND organization_id = parent
    ) THEN
        RAISE EXCEPTION 'Association requires exact parent Customer account';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION cbms_review_association_suspension() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM cbms_authority_scope_review_for(NEW.user_id,
        (SELECT parent_organization_id FROM business_entities WHERE id = NEW.unit_id), NEW.unit_id, false);
    RETURN NULL;
END $$;
CREATE TRIGGER authorization_review_unit_suspension AFTER UPDATE OF suspended_at ON user_business_associations
    FOR EACH ROW WHEN (OLD.suspended_at IS NULL AND NEW.suspended_at IS NOT NULL)
    EXECUTE FUNCTION cbms_review_association_suspension();

CREATE FUNCTION cbms_role_assignment_live_unit_association() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM authorization_roles role JOIN user_business_associations association
            ON association.unit_id = role.owner_id AND association.user_id = NEW.account_id
        WHERE role.id = NEW.role_id AND role.owner_kind IN ('distributor','shop')
            AND association.suspended_at IS NOT NULL AND association.ended_at IS NULL
    ) THEN
        RAISE EXCEPTION 'Assignment requires a current exact unit association';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER role_assignment_live_unit_association BEFORE INSERT ON authorization_role_assignments
    FOR EACH ROW EXECUTE FUNCTION cbms_role_assignment_live_unit_association();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Association lifecycle evidence must not be discarded.');
    }
};
