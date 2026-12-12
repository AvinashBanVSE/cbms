<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensitive_clearance_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('governing_type', 20);
            $table->uuid('governing_id');
            $table->string('subject_kind', 8);
            $table->uuid('subject_id');
            $table->uuid('business_id');
            $table->string('resource_key', 100);
            $table->string('operation_key', 100);
            $table->string('field_key', 100);
            $table->string('target_key', 150);
            $table->string('state', 12);
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6)->nullable();
            $table->unsignedBigInteger('version');
            $table->uuid('issuer_id');
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['subject_kind', 'subject_id', 'state', 'ends_at'], 'clearance_subject_effective');
            $table->index(['business_id', 'resource_key', 'operation_key', 'field_key', 'target_key'], 'clearance_boundary_lookup');
        });
        DB::statement("ALTER TABLE sensitive_clearance_grants ADD CONSTRAINT clearance_grant_shape CHECK (
            governing_type IN ('main','provider','organization','distributor','shop') AND
            subject_kind IN ('user','role') AND state IN ('Active','Suspended','Expired','Revoked','Terminated') AND
            version > 0 AND starts_at < COALESCE(ends_at, 'infinity'::timestamptz) AND
            length(btrim(resource_key)) > 0 AND length(btrim(operation_key)) > 0 AND
            length(btrim(field_key)) > 0 AND length(btrim(target_key)) > 0 AND length(btrim(reason)) > 0
        )");
        Schema::create('sensitive_clearance_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('grant_id');
            $table->unsignedBigInteger('version');
            $table->string('event', 16);
            $table->uuid('actor_id');
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('grant_id')->references('id')->on('sensitive_clearance_grants')->restrictOnDelete();
            $table->unique(['grant_id', 'version'], 'clearance_history_version');
        });
        Schema::create('sensitive_clearance_role_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('grant_id');
            $table->uuid('role_id');
            $table->uuid('assignment_id');
            $table->unsignedBigInteger('role_version');
            $table->unsignedBigInteger('grant_version');
            $table->timestampTz('reviewed_at', 6);
            $table->foreign('grant_id')->references('id')->on('sensitive_clearance_grants')->restrictOnDelete();
            $table->foreign('role_id')->references('id')->on('authorization_roles')->restrictOnDelete();
            $table->foreign('assignment_id')->references('id')->on('authorization_role_assignments')->restrictOnDelete();
            $table->unique(['grant_id', 'assignment_id', 'role_version', 'grant_version'], 'clearance_role_review_once');
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE sensitive_clearance_grants ENABLE ROW LEVEL SECURITY;
ALTER TABLE sensitive_clearance_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE sensitive_clearance_role_reviews ENABLE ROW LEVEL SECURITY;
ALTER TABLE sensitive_clearance_history ADD CONSTRAINT clearance_history_event CHECK (
    event IN ('Granted','Modified','Suspended','Restored','Revoked','Expired','Terminated') AND
    version > 0 AND length(btrim(reason)) > 0 AND jsonb_typeof(snapshot) = 'object'
);
CREATE FUNCTION cbms_clearance_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Clearance History is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER clearance_history_immutable BEFORE UPDATE OR DELETE ON sensitive_clearance_history
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();
CREATE TRIGGER clearance_role_review_immutable BEFORE UPDATE OR DELETE ON sensitive_clearance_role_reviews
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();
CREATE FUNCTION cbms_clearance_grant_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR
       NEW.id IS DISTINCT FROM OLD.id OR NEW.governing_type IS DISTINCT FROM OLD.governing_type OR
       NEW.governing_id IS DISTINCT FROM OLD.governing_id OR NEW.subject_kind IS DISTINCT FROM OLD.subject_kind OR
       NEW.subject_id IS DISTINCT FROM OLD.subject_id OR NEW.business_id IS DISTINCT FROM OLD.business_id OR
       NEW.issuer_id IS DISTINCT FROM OLD.issuer_id OR NEW.reason IS DISTINCT FROM OLD.reason OR
       NEW.version <> OLD.version + 1 OR NOT (
           (OLD.state = 'Active' AND NEW.state IN ('Suspended','Expired','Revoked','Terminated')) OR
           (OLD.state = 'Suspended' AND NEW.state IN ('Active','Expired','Revoked','Terminated'))
       ) AND NOT (
           OLD.state = NEW.state AND OLD.state IN ('Active','Suspended') AND
           (NEW.resource_key IS DISTINCT FROM OLD.resource_key OR NEW.operation_key IS DISTINCT FROM OLD.operation_key OR
            NEW.field_key IS DISTINCT FROM OLD.field_key OR NEW.target_key IS DISTINCT FROM OLD.target_key OR
            NEW.starts_at IS DISTINCT FROM OLD.starts_at OR NEW.ends_at IS DISTINCT FROM OLD.ends_at)
       ) OR
       NOT (NEW.resource_key ~ '^[a-z][a-z0-9_.]*$' AND NEW.operation_key ~ '^[a-z][a-z0-9_.]*$' AND
            NEW.field_key ~ '^[a-z][a-z0-9_.]*$' AND length(btrim(NEW.target_key)) > 0 AND
            NEW.starts_at < COALESCE(NEW.ends_at, 'infinity'::timestamptz)) OR
       (NEW.state = 'Expired' AND OLD.ends_at IS NOT NULL AND clock_timestamp() < OLD.ends_at) OR
       (NEW.state = 'Active' AND OLD.state <> 'Active' AND NOT EXISTS (SELECT 1 FROM sensitive_clearance_history h
           WHERE h.grant_id = OLD.id AND h.event = 'Restored' AND h.version = NEW.version)) OR
       NOT EXISTS (SELECT 1 FROM sensitive_clearance_history h WHERE h.grant_id = OLD.id AND h.version = NEW.version
           AND h.event = CASE WHEN NEW.state = OLD.state THEN 'Modified'
               WHEN NEW.state = 'Active' THEN 'Restored' WHEN NEW.state = 'Suspended' THEN 'Suspended'
               WHEN NEW.state = 'Expired' THEN 'Expired' WHEN NEW.state = 'Revoked' THEN 'Revoked'
               WHEN NEW.state = 'Terminated' THEN 'Terminated' END
           AND h.snapshot->>'reason' = h.reason AND h.snapshot->>'state' = NEW.state
           AND h.snapshot->>'version' = NEW.version::text)
    THEN RAISE EXCEPTION 'Invalid clearance grant transition or missing independent history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER clearance_grant_transition BEFORE UPDATE OR DELETE ON sensitive_clearance_grants
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_grant_guard();
CREATE FUNCTION cbms_clearance_transition_history_required() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_event text;
BEGIN
    expected_event := CASE WHEN NEW.state = OLD.state THEN 'Modified' ELSE CASE NEW.state
        WHEN 'Active' THEN 'Restored' WHEN 'Suspended' THEN 'Suspended' WHEN 'Expired' THEN 'Expired'
        WHEN 'Revoked' THEN 'Revoked' WHEN 'Terminated' THEN 'Terminated' END END;
    IF expected_event IS NULL OR NOT EXISTS (
        SELECT 1 FROM sensitive_clearance_history h WHERE h.grant_id = NEW.id AND h.version = NEW.version
            AND h.event = expected_event AND h.snapshot->>'reason' = h.reason
            AND h.snapshot->>'governing_type' = NEW.governing_type AND h.snapshot->>'governing_id' = NEW.governing_id::text
            AND h.snapshot->>'subject_kind' = NEW.subject_kind AND h.snapshot->>'subject_id' = NEW.subject_id::text
            AND h.snapshot->>'business_id' = NEW.business_id::text AND h.snapshot->>'resource_key' = NEW.resource_key
            AND h.snapshot->>'operation_key' = NEW.operation_key AND h.snapshot->>'field_key' = NEW.field_key
            AND h.snapshot->>'target_key' = NEW.target_key AND h.snapshot->>'state' = NEW.state
            AND h.snapshot->>'version' = NEW.version::text
            AND (h.snapshot->>'starts_at')::timestamptz = NEW.starts_at
            AND (NULLIF(h.snapshot->>'ends_at', '')::timestamptz) IS NOT DISTINCT FROM NEW.ends_at
            AND (NEW.state <> 'Active' OR OLD.state = 'Active' OR (
                jsonb_typeof(h.snapshot->'restoration') = 'object' AND
                h.snapshot->'restoration'->>'grant_id' = NEW.id::text AND
                h.snapshot->'restoration'->>'grant_version' = OLD.version::text AND
                h.snapshot->'restoration'->>'governing_type' = NEW.governing_type AND
                h.snapshot->'restoration'->>'governing_id' = NEW.governing_id::text AND
                h.snapshot->'restoration'->>'actor_id' = h.actor_id::text AND
                h.snapshot->'restoration'->>'cause' IN ('explicit_clearance_suspension','account_restored',
                    'role_reactivated','role_assignment_restored','scope_regranted','target_restored',
                    'permission_restored','business_restored','permission_freeze_reactivated') AND
                h.snapshot->'restoration'->>'source_reference' ~ '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$' AND
                (h.snapshot->'restoration'->>'source_version')::bigint > 0 AND
                h.snapshot->'restoration'->>'evaluated_at' IS NOT NULL AND
                (h.snapshot->'restoration'->>'cause' = 'explicit_clearance_suspension' OR
                    h.snapshot->'restoration'->>'review_reference' ~ '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')
            ))
    ) THEN RAISE EXCEPTION 'Clearance transition requires exact independent history'; END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER clearance_transition_history_required AFTER UPDATE ON sensitive_clearance_grants
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_clearance_transition_history_required();
CREATE FUNCTION cbms_clearance_initial_history_required() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM sensitive_clearance_history h WHERE h.grant_id = NEW.id AND h.version = 1
        AND h.event = 'Granted' AND h.actor_id = NEW.issuer_id AND h.reason = NEW.reason
        AND h.snapshot->>'governing_type' = NEW.governing_type AND h.snapshot->>'governing_id' = NEW.governing_id::text
        AND h.snapshot->>'subject_kind' = NEW.subject_kind AND h.snapshot->>'subject_id' = NEW.subject_id::text
        AND h.snapshot->>'business_id' = NEW.business_id::text AND h.snapshot->>'resource_key' = NEW.resource_key
        AND h.snapshot->>'operation_key' = NEW.operation_key AND h.snapshot->>'field_key' = NEW.field_key
        AND h.snapshot->>'target_key' = NEW.target_key AND h.snapshot->>'state' = NEW.state
        AND h.snapshot->>'version' = NEW.version::text) THEN
        RAISE EXCEPTION 'Clearance grant requires exact initial history';
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER clearance_initial_history_required AFTER INSERT ON sensitive_clearance_grants
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_clearance_initial_history_required();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Sensitive Clearance grant history must not be discarded.');
    }
};
