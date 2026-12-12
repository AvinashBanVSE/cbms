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
        Schema::create('organization_data_classifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('business_entities')->restrictOnDelete();
            $table->foreignUuid('target_business_id')->constrained('business_entities')->restrictOnDelete();
            $table->string('element_identity', 160);
            $table->string('resource_key', 100);
            $table->string('field_key', 100);
            $table->string('classification', 9)->default('sensitive');
            $table->string('state', 8)->default('Active');
            $table->unsignedBigInteger('version')->default(1);
            $table->uuid('created_by');
            $table->uuid('updated_by');
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['organization_id', 'target_business_id', 'element_identity'], 'org_data_classification_identity');
            $table->foreign('created_by')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('user_masters')->restrictOnDelete();
            $table->index(['target_business_id', 'element_identity', 'state'], 'org_data_classification_effective');
        });
        DB::statement("ALTER TABLE organization_data_classifications ADD CONSTRAINT org_data_classification_shape CHECK (
            classification = 'sensitive' AND state IN ('Active','Removed') AND version > 0 AND
            length(btrim(element_identity)) > 0 AND length(btrim(resource_key)) > 0 AND
            length(btrim(field_key)) > 0 AND length(btrim(reason)) > 0
        )");

        Schema::create('organization_data_classification_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('configuration_id');
            $table->unsignedBigInteger('version');
            $table->string('event', 12);
            $table->uuid('actor_id');
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('configuration_id')->references('id')->on('organization_data_classifications')->restrictOnDelete();
            $table->foreign('actor_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->unique(['configuration_id', 'version'], 'org_data_classification_history_version');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE organization_data_classifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE organization_data_classification_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE organization_data_classification_history ADD CONSTRAINT org_data_classification_history_shape CHECK (
    event IN ('Strengthened','Removed','Restored') AND version > 0 AND length(btrim(reason)) > 0 AND
    jsonb_typeof(snapshot) = 'object'
);
CREATE FUNCTION cbms_org_data_classification_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Organization classification history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER org_data_classification_history_immutable BEFORE UPDATE OR DELETE
    ON organization_data_classification_history FOR EACH ROW EXECUTE FUNCTION cbms_org_data_classification_history_guard();
CREATE FUNCTION cbms_org_data_classification_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_event text;
BEGIN
    expected_event := CASE WHEN OLD.state = 'Removed' AND NEW.state = 'Active' THEN 'Restored'
        WHEN OLD.state = 'Active' AND NEW.state = 'Removed' THEN 'Removed' END;
    IF TG_OP = 'DELETE' OR NEW.id IS DISTINCT FROM OLD.id OR
       NEW.organization_id IS DISTINCT FROM OLD.organization_id OR
       NEW.target_business_id IS DISTINCT FROM OLD.target_business_id OR
       NEW.element_identity IS DISTINCT FROM OLD.element_identity OR
       NEW.resource_key IS DISTINCT FROM OLD.resource_key OR NEW.field_key IS DISTINCT FROM OLD.field_key OR
       NEW.classification IS DISTINCT FROM OLD.classification OR NEW.created_by IS DISTINCT FROM OLD.created_by OR
       NEW.created_at IS DISTINCT FROM OLD.created_at OR NEW.version <> OLD.version + 1 OR
       expected_event IS NULL OR NOT EXISTS (
           SELECT 1 FROM organization_data_classification_history h
           WHERE h.configuration_id = OLD.id AND h.version = NEW.version AND h.event = expected_event AND
             h.actor_id = NEW.updated_by AND h.reason = NEW.reason AND
             h.snapshot->>'organization_id' = NEW.organization_id::text AND
             h.snapshot->>'target_business_id' = NEW.target_business_id::text AND
             h.snapshot->>'element_identity' = NEW.element_identity AND
             h.snapshot->>'state' = NEW.state AND h.snapshot->>'version' = NEW.version::text
       ) THEN RAISE EXCEPTION 'Invalid Organization classification change or missing history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER org_data_classification_transition BEFORE UPDATE OR DELETE
    ON organization_data_classifications FOR EACH ROW EXECUTE FUNCTION cbms_org_data_classification_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS org_data_classification_transition ON organization_data_classifications;
DROP FUNCTION IF EXISTS cbms_org_data_classification_guard();
DROP TRIGGER IF EXISTS org_data_classification_history_immutable ON organization_data_classification_history;
DROP FUNCTION IF EXISTS cbms_org_data_classification_history_guard();
SQL);
        Schema::dropIfExists('organization_data_classification_history');
        Schema::dropIfExists('organization_data_classifications');
    }
};
