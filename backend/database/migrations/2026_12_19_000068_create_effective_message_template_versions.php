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
        Schema::create('communication_message_template_effective_versions', function (Blueprint $table): void {
            $table->uuid('variant_id')->primary();
            $table->uuid('version_id');
            $table->unsignedBigInteger('generation');
            $table->uuid('applicability_reference');
            $table->uuid('validation_reference');
            $table->uuid('impact_review_reference');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('updated_at', 6);
            $table->foreign('variant_id')->references('id')->on('communication_message_template_variants')->restrictOnDelete();
            $table->foreign(['version_id', 'variant_id'], 'communication_effective_template_version_variant')
                ->references(['id', 'variant_id'])->on('communication_message_template_variant_versions')->restrictOnDelete();
        });

        Schema::create('communication_message_template_effective_version_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('variant_id');
            $table->unsignedBigInteger('generation');
            $table->uuid('previous_version_id')->nullable();
            $table->uuid('version_id');
            $table->uuid('applicability_reference');
            $table->uuid('validation_reference');
            $table->uuid('impact_review_reference');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('variant_id')->references('id')->on('communication_message_template_variants')->restrictOnDelete();
            $table->foreign(['version_id', 'variant_id'], 'communication_effective_template_history_version_variant')
                ->references(['id', 'variant_id'])->on('communication_message_template_variant_versions')->restrictOnDelete();
            $table->foreign(['previous_version_id', 'variant_id'], 'communication_effective_template_history_previous_variant')
                ->references(['id', 'variant_id'])->on('communication_message_template_variant_versions')->restrictOnDelete();
            $table->unique(['variant_id', 'generation'], 'communication_effective_template_history_generation');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_message_template_effective_versions ADD CONSTRAINT communication_effective_template_shape CHECK (
    generation > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_message_template_effective_version_history ADD CONSTRAINT communication_effective_template_history_shape CHECK (
    generation > 0 AND jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE FUNCTION cbms_effective_message_template_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Effective message template history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_effective_message_template_history_immutable
    BEFORE UPDATE OR DELETE ON communication_message_template_effective_version_history
    FOR EACH ROW EXECUTE FUNCTION cbms_effective_message_template_history_guard();
CREATE TRIGGER communication_effective_message_template_history_no_truncate
    BEFORE TRUNCATE ON communication_message_template_effective_version_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_effective_message_template_history_guard();

CREATE FUNCTION cbms_effective_message_template_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_generation bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Effective message template selection is preserved'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM communication_message_template_variant_versions v
        JOIN communication_message_template_variants x ON x.id = v.variant_id
        JOIN communication_message_templates t ON t.id = x.template_id
        WHERE v.id = NEW.version_id AND v.variant_id = NEW.variant_id AND v.state = 'published' AND t.state <> 'archived'
    ) THEN RAISE EXCEPTION 'Effective message template version must be Published under a non-Archived parent'; END IF;
    IF TG_OP = 'INSERT' THEN
        expected_generation := 1;
    ELSE
        IF NEW.variant_id IS DISTINCT FROM OLD.variant_id THEN RAISE EXCEPTION 'Effective message template identity is immutable'; END IF;
        expected_generation := OLD.generation + 1;
    END IF;
    IF NEW.generation <> expected_generation OR NOT EXISTS (
        SELECT 1 FROM communication_message_template_effective_version_history h
        WHERE h.variant_id = NEW.variant_id AND h.generation = NEW.generation AND h.version_id = NEW.version_id
          AND h.applicability_reference = NEW.applicability_reference
          AND h.validation_reference = NEW.validation_reference AND h.impact_review_reference = NEW.impact_review_reference
          AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
          AND h.snapshot->>'generation' = NEW.generation::text AND h.snapshot->>'version_id' = NEW.version_id::text
          AND h.snapshot->>'applicability_reference' = NEW.applicability_reference::text
          AND h.snapshot->>'validation_reference' = NEW.validation_reference::text
          AND h.snapshot->>'impact_review_reference' = NEW.impact_review_reference::text
    ) THEN RAISE EXCEPTION 'Effective message template selection requires exact append-only history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_effective_message_template_guard
    BEFORE INSERT OR UPDATE OR DELETE ON communication_message_template_effective_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_effective_message_template_guard();
CREATE TRIGGER communication_effective_message_template_no_truncate
    BEFORE TRUNCATE ON communication_message_template_effective_versions
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_effective_message_template_history_guard();

ALTER TABLE communication_message_template_effective_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_message_template_effective_version_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_effective_message_template_no_truncate ON communication_message_template_effective_versions;
DROP TRIGGER IF EXISTS communication_effective_message_template_guard ON communication_message_template_effective_versions;
DROP FUNCTION IF EXISTS cbms_effective_message_template_guard();
DROP TRIGGER IF EXISTS communication_effective_message_template_history_no_truncate ON communication_message_template_effective_version_history;
DROP TRIGGER IF EXISTS communication_effective_message_template_history_immutable ON communication_message_template_effective_version_history;
DROP FUNCTION IF EXISTS cbms_effective_message_template_history_guard();
SQL);
        Schema::dropIfExists('communication_message_template_effective_version_history');
        Schema::dropIfExists('communication_message_template_effective_versions');
    }
};
