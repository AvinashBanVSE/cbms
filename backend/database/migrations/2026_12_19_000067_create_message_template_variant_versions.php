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
        Schema::create('communication_message_template_variants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('template_id');
            $table->string('channel', 50);
            $table->string('language', 10);
            $table->jsonb('applicability');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('template_id')->references('id')->on('communication_message_templates')->restrictOnDelete();
            $table->unique(['template_id', 'channel', 'language', 'applicability'], 'communication_message_template_variant_identity');
        });

        Schema::create('communication_message_template_variant_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('variant_id');
            $table->unsignedBigInteger('version');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('state', 10)->default('draft');
            $table->string('contract_identity', 150);
            $table->unsignedInteger('contract_version');
            $table->text('source');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('variant_id')->references('id')->on('communication_message_template_variants')->restrictOnDelete();
            $table->unique(['variant_id', 'version'], 'communication_message_template_variant_version_number');
            $table->unique(['id', 'variant_id'], 'communication_message_template_variant_version_identity');
        });

        Schema::create('communication_message_template_variant_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('version_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('version_id')->references('id')->on('communication_message_template_variant_versions')->restrictOnDelete();
            $table->unique(['version_id', 'revision'], 'communication_message_template_variant_history_revision');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_message_template_variants ADD CONSTRAINT communication_message_template_variant_shape CHECK (
    channel ~ '^[a-z][a-z0-9_.-]{0,49}$' AND language ~ '^[a-z]{2,3}(-[A-Z]{2})?$' AND
    jsonb_typeof(applicability) = 'object' AND NOT cbms_communication_contains_protected_key(applicability) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_message_template_variant_versions ADD CONSTRAINT communication_message_template_variant_version_shape CHECK (
    version > 0 AND revision > 0 AND state IN ('draft', 'published', 'discarded') AND
    contract_identity ~ '^[a-z][a-z0-9_.-]{0,149}$' AND contract_version > 0 AND
    octet_length(source) BETWEEN 1 AND 100000 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_message_template_variant_history ADD CONSTRAINT communication_message_template_variant_history_shape CHECK (
    revision > 0 AND action IN ('created', 'edited', 'published', 'discarded') AND
    to_state IN ('draft', 'published', 'discarded') AND
    (from_state IS NULL OR from_state IN ('draft', 'published', 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE UNIQUE INDEX communication_message_template_variant_one_draft
    ON communication_message_template_variant_versions(variant_id) WHERE state = 'draft';

CREATE FUNCTION cbms_message_template_variant_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Message template variant history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_message_template_variant_history_immutable
    BEFORE UPDATE OR DELETE ON communication_message_template_variant_history
    FOR EACH ROW EXECUTE FUNCTION cbms_message_template_variant_history_guard();
CREATE TRIGGER communication_message_template_variant_history_no_truncate
    BEFORE TRUNCATE ON communication_message_template_variant_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_message_template_variant_history_guard();

CREATE FUNCTION cbms_message_template_variant_identity_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Message template variant identity is immutable'; END IF;
    IF NOT EXISTS (SELECT 1 FROM communication_message_templates t
        WHERE t.id = NEW.template_id AND t.state <> 'archived') THEN
        RAISE EXCEPTION 'Message template variant parent is unavailable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_message_template_variant_identity_immutable
    BEFORE INSERT OR UPDATE OR DELETE ON communication_message_template_variants
    FOR EACH ROW EXECUTE FUNCTION cbms_message_template_variant_identity_guard();

CREATE FUNCTION cbms_message_template_variant_version_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Message template variant version identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 OR NOT EXISTS (
            SELECT 1 FROM communication_message_template_variants v
            JOIN communication_message_templates t ON t.id = v.template_id
            WHERE v.id = NEW.variant_id AND t.state <> 'archived'
        ) THEN RAISE EXCEPTION 'Message template variant version must begin in Draft under a non-Archived parent'; END IF;
        RETURN NEW;
    END IF;
    IF OLD.state = 'draft' AND NEW.state = 'draft' THEN
        expected_action := 'edited';
    ELSIF OLD.state = 'draft' AND NEW.state = 'published' THEN
        expected_action := 'published';
    ELSIF OLD.state = 'draft' AND NEW.state = 'discarded' THEN
        expected_action := 'discarded';
    ELSE
        RAISE EXCEPTION 'Published and Discarded variant versions are terminal';
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM communication_message_template_variants v
        JOIN communication_message_templates t ON t.id = v.template_id
        WHERE v.id = OLD.variant_id AND t.state <> 'archived'
    ) THEN RAISE EXCEPTION 'Message template variant parent is unavailable'; END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.variant_id IS DISTINCT FROM OLD.variant_id OR
       NEW.version IS DISTINCT FROM OLD.version OR NEW.created_at IS DISTINCT FROM OLD.created_at OR
       NEW.revision <> OLD.revision + 1 OR
       (NEW.state IS DISTINCT FROM OLD.state AND
         (NEW.contract_identity IS DISTINCT FROM OLD.contract_identity OR
          NEW.contract_version IS DISTINCT FROM OLD.contract_version OR NEW.source IS DISTINCT FROM OLD.source)) OR
       NOT EXISTS (
           SELECT 1 FROM communication_message_template_variant_history h
           WHERE h.version_id = OLD.id AND h.revision = NEW.revision AND h.action = expected_action
             AND h.from_state IS NOT DISTINCT FROM OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'version_id' = NEW.id::text AND h.snapshot->>'variant_id' = NEW.variant_id::text
             AND h.snapshot->>'version' = NEW.version::text AND h.snapshot->>'revision' = NEW.revision::text
             AND h.snapshot->>'state' = NEW.state AND h.snapshot->>'contract_identity' = NEW.contract_identity
             AND h.snapshot->>'contract_version' = NEW.contract_version::text AND h.snapshot->>'source' = NEW.source
       ) THEN RAISE EXCEPTION 'Invalid message template variant version mutation or missing history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_message_template_variant_version_guard
    BEFORE INSERT OR UPDATE OR DELETE ON communication_message_template_variant_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_message_template_variant_version_guard();

ALTER TABLE communication_message_template_variants ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_message_template_variant_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_message_template_variant_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_message_template_variant_version_guard ON communication_message_template_variant_versions;
DROP FUNCTION IF EXISTS cbms_message_template_variant_version_guard();
DROP TRIGGER IF EXISTS communication_message_template_variant_identity_immutable ON communication_message_template_variants;
DROP FUNCTION IF EXISTS cbms_message_template_variant_identity_guard();
DROP TRIGGER IF EXISTS communication_message_template_variant_history_no_truncate ON communication_message_template_variant_history;
DROP TRIGGER IF EXISTS communication_message_template_variant_history_immutable ON communication_message_template_variant_history;
DROP FUNCTION IF EXISTS cbms_message_template_variant_history_guard();
SQL);
        Schema::dropIfExists('communication_message_template_variant_history');
        Schema::dropIfExists('communication_message_template_variant_versions');
        Schema::dropIfExists('communication_message_template_variants');
    }
};
