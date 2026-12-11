<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_business_identity_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.id IS DISTINCT FROM OLD.id OR NEW.kind IS DISTINCT FROM OLD.kind OR
           NEW.parent_organization_id IS DISTINCT FROM OLD.parent_organization_id OR
           NEW.professional_identity_id IS DISTINCT FROM OLD.professional_identity_id THEN
            RAISE EXCEPTION 'Business identity and structural parent are immutable';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.state <> 'Draft' OR NEW.version <> 1 OR NEW.lifecycle_operation_id IS NOT NULL OR
       NEW.lifecycle_actor IS NOT NULL OR NEW.lifecycle_reason IS NOT NULL OR
       NEW.lifecycle_approval_reference IS NOT NULL OR NEW.lifecycle_effective_at IS NOT NULL THEN
        RAISE EXCEPTION 'Business foundation begins without lifecycle evidence';
    END IF;
    RETURN NEW;
END $$;
CREATE OR REPLACE FUNCTION cbms_business_lifecycle() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.state IS NOT DISTINCT FROM OLD.state THEN
        IF NEW.version IS DISTINCT FROM OLD.version OR
           NEW.lifecycle_operation_id IS DISTINCT FROM OLD.lifecycle_operation_id OR
           NEW.lifecycle_actor IS DISTINCT FROM OLD.lifecycle_actor OR
           NEW.lifecycle_reason IS DISTINCT FROM OLD.lifecycle_reason OR
           NEW.lifecycle_approval_reference IS DISTINCT FROM OLD.lifecycle_approval_reference OR
           NEW.lifecycle_effective_at IS DISTINCT FROM OLD.lifecycle_effective_at THEN
            RAISE EXCEPTION 'Lifecycle evidence requires a transition';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.version <> OLD.version + 1 OR NEW.lifecycle_operation_id IS NULL OR
       length(btrim(coalesce(NEW.lifecycle_actor, ''))) = 0 OR
       length(btrim(coalesce(NEW.lifecycle_reason, ''))) = 0 OR NEW.lifecycle_effective_at IS NULL OR NOT (
        (OLD.state = 'Draft' AND NEW.state IN ('Pending Verification', 'Active', 'Closed')) OR
        (OLD.state = 'Pending Verification' AND NEW.state IN ('Active', 'Closed')) OR
        (OLD.state = 'Active' AND NEW.state IN ('Suspended', 'Deactivated', 'Closed')) OR
        (OLD.state = 'Suspended' AND NEW.state IN ('Active', 'Deactivated', 'Closed')) OR
        (OLD.state = 'Deactivated' AND NEW.state IN ('Active', 'Closed'))
    ) THEN RAISE EXCEPTION 'Invalid business lifecycle transition'; END IF;
    IF OLD.kind = 'organization' AND EXISTS (
        SELECT 1 FROM business_entities WHERE parent_organization_id = OLD.id AND state <> 'Closed'
    ) THEN RAISE EXCEPTION 'Parent lifecycle requires coordinated child operation'; END IF;
    INSERT INTO business_lifecycle_history (operation_id, business_id, prior_state, next_state, version,
        actor_reference, reason, approval_reference, effective_at, recorded_at)
    VALUES (NEW.lifecycle_operation_id, NEW.id, OLD.state, NEW.state, NEW.version, NEW.lifecycle_actor,
        NEW.lifecycle_reason, NEW.lifecycle_approval_reference, NEW.lifecycle_effective_at, clock_timestamp());
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Business lifecycle evidence cannot be rolled back to mutable constraints.');
    }
};
