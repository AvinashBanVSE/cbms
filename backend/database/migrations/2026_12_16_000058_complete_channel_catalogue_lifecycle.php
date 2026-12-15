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
        Schema::table('communication_channel_contract_versions', function (Blueprint $table): void {
            $table->unique(['id', 'catalogue_id', 'revision'], 'communication_contract_selected_identity');
        });

        Schema::create('communication_channel_effective_contracts', function (Blueprint $table): void {
            $table->uuid('catalogue_id')->primary();
            $table->uuid('contract_version_id');
            $table->unsignedBigInteger('contract_revision');
            $table->unsignedBigInteger('generation');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('updated_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('communication_channel_catalogues')->restrictOnDelete();
            $table->foreign(['contract_version_id', 'catalogue_id', 'contract_revision'], 'communication_effective_contract_exact_version')
                ->references(['id', 'catalogue_id', 'revision'])->on('communication_channel_contract_versions')->restrictOnDelete();
        });

        Schema::create('communication_channel_effective_contract_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('catalogue_id');
            $table->unsignedBigInteger('generation');
            $table->string('action', 20);
            $table->uuid('contract_version_id');
            $table->unsignedBigInteger('contract_revision');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('communication_channel_catalogues')->restrictOnDelete();
            $table->foreign(['contract_version_id', 'catalogue_id', 'contract_revision'], 'communication_effective_history_exact_version')
                ->references(['id', 'catalogue_id', 'revision'])->on('communication_channel_contract_versions')->restrictOnDelete();
            $table->unique(['catalogue_id', 'generation'], 'communication_effective_history_generation');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_channel_catalogue_history DROP CONSTRAINT communication_catalogue_history_shape;
ALTER TABLE communication_channel_catalogue_history ADD CONSTRAINT communication_catalogue_history_shape CHECK (
    action IN ('registered', 'metadata_edit', 'activated', 'deactivated', 'archived') AND version > 0 AND
    to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE OR REPLACE FUNCTION cbms_communication_catalogue_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Communication channel catalogue identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.version <> 1 THEN
            RAISE EXCEPTION 'Communication channel catalogue begins in Draft';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.state = OLD.state THEN
        IF OLD.state <> 'draft' THEN
            RAISE EXCEPTION 'Communication catalogue metadata is editable only when Draft';
        END IF;
        expected_action := 'metadata_edit';
    ELSE
        expected_action := CASE NEW.state
            WHEN 'active' THEN 'activated'
            WHEN 'inactive' THEN 'deactivated'
            WHEN 'archived' THEN 'archived'
            ELSE ''
        END;
        IF NOT (
            (OLD.state = 'draft' AND NEW.state IN ('active', 'archived')) OR
            (OLD.state = 'active' AND NEW.state IN ('inactive', 'archived')) OR
            (OLD.state = 'inactive' AND NEW.state IN ('active', 'archived'))
        ) THEN RAISE EXCEPTION 'Invalid communication catalogue lifecycle transition'; END IF;
        IF NEW.metadata IS DISTINCT FROM OLD.metadata THEN
            RAISE EXCEPTION 'Communication catalogue lifecycle cannot edit metadata';
        END IF;
        IF NEW.state = 'active' AND NOT EXISTS (
            SELECT 1 FROM communication_channel_effective_contracts selected
            JOIN communication_channel_contract_versions contract
              ON contract.id = selected.contract_version_id AND contract.catalogue_id = selected.catalogue_id
            WHERE selected.catalogue_id = NEW.id AND contract.state = 'published'
              AND contract.revision = selected.contract_revision
        ) THEN RAISE EXCEPTION 'Active communication channel requires a current Published contract'; END IF;
    END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.channel IS DISTINCT FROM OLD.channel OR
       NEW.created_at IS DISTINCT FROM OLD.created_at OR NEW.version <> OLD.version + 1 OR NOT EXISTS (
           SELECT 1 FROM communication_channel_catalogue_history h
           WHERE h.catalogue_id = OLD.id AND h.version = NEW.version AND h.action = expected_action
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'channel' = NEW.channel
             AND h.snapshot->>'state' = NEW.state AND (h.snapshot->'metadata') = NEW.metadata
             AND h.snapshot->>'version' = NEW.version::text
       ) THEN RAISE EXCEPTION 'Invalid communication catalogue change or missing history'; END IF;
    RETURN NEW;
END $$;

ALTER TABLE communication_channel_effective_contracts ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_channel_effective_contract_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_channel_effective_contracts ADD CONSTRAINT communication_effective_contract_shape CHECK (
    generation > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_channel_effective_contract_history ADD CONSTRAINT communication_effective_history_shape CHECK (
    action = 'selected' AND generation > 0 AND jsonb_typeof(snapshot) = 'object' AND
    NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE FUNCTION cbms_communication_effective_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Communication effective contract history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_effective_history_immutable BEFORE UPDATE OR DELETE
    ON communication_channel_effective_contract_history FOR EACH ROW EXECUTE FUNCTION cbms_communication_effective_history_guard();
CREATE TRIGGER communication_effective_history_no_truncate BEFORE TRUNCATE
    ON communication_channel_effective_contract_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_effective_history_guard();

CREATE FUNCTION cbms_communication_effective_contract_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_generation bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Effective communication contract selection is preserved'; END IF;
    expected_generation := CASE WHEN TG_OP = 'INSERT' THEN 1 ELSE OLD.generation + 1 END;
    IF (TG_OP = 'INSERT' AND NEW.generation <> 1) OR
       (TG_OP = 'UPDATE' AND (NEW.catalogue_id IS DISTINCT FROM OLD.catalogue_id OR NEW.generation <> expected_generation)) OR
       NOT EXISTS (
           SELECT 1 FROM communication_channel_catalogues catalogue
           JOIN communication_channel_contract_versions contract
             ON contract.catalogue_id = catalogue.id AND contract.id = NEW.contract_version_id
           JOIN communication_channel_effective_contract_history history
             ON history.catalogue_id = NEW.catalogue_id AND history.generation = NEW.generation
            AND history.contract_version_id = NEW.contract_version_id AND history.contract_revision = NEW.contract_revision
           WHERE catalogue.id = NEW.catalogue_id AND catalogue.state <> 'archived'
             AND contract.state = 'published' AND contract.revision = NEW.contract_revision
             AND history.action = 'selected' AND history.actor_reference = NEW.actor_reference
             AND history.reason = NEW.reason
             AND history.snapshot->>'catalogue_id' = NEW.catalogue_id::text
             AND history.snapshot->>'contract_version_id' = NEW.contract_version_id::text
             AND history.snapshot->>'contract_revision' = NEW.contract_revision::text
             AND history.snapshot->>'generation' = NEW.generation::text
       ) THEN RAISE EXCEPTION 'Invalid effective communication contract selection or missing history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_effective_contract_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_channel_effective_contracts FOR EACH ROW EXECUTE FUNCTION cbms_communication_effective_contract_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_channel_effective_contracts) OR
       EXISTS (SELECT 1 FROM communication_channel_effective_contract_history) OR
       EXISTS (SELECT 1 FROM communication_channel_catalogues WHERE state <> 'draft') OR
       EXISTS (SELECT 1 FROM communication_channel_catalogue_history WHERE action IN ('activated', 'deactivated', 'archived')) THEN
        RAISE EXCEPTION 'Effective selections and channel lifecycle evidence prevent rollback';
    END IF;
END $$;

DROP TRIGGER IF EXISTS communication_effective_contract_guard ON communication_channel_effective_contracts;
DROP FUNCTION IF EXISTS cbms_communication_effective_contract_guard();
DROP TRIGGER IF EXISTS communication_effective_history_immutable ON communication_channel_effective_contract_history;
DROP TRIGGER IF EXISTS communication_effective_history_no_truncate ON communication_channel_effective_contract_history;
DROP FUNCTION IF EXISTS cbms_communication_effective_history_guard();
DROP TABLE communication_channel_effective_contract_history;
DROP TABLE communication_channel_effective_contracts;
ALTER TABLE communication_channel_contract_versions DROP CONSTRAINT communication_contract_selected_identity;

ALTER TABLE communication_channel_catalogue_history DROP CONSTRAINT communication_catalogue_history_shape;
ALTER TABLE communication_channel_catalogue_history ADD CONSTRAINT communication_catalogue_history_shape CHECK (
    action IN ('registered', 'metadata_edit') AND version > 0 AND
    to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE OR REPLACE FUNCTION cbms_communication_catalogue_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Communication channel catalogue identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.version <> 1 THEN
            RAISE EXCEPTION 'Communication channel catalogue begins in Draft';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.channel IS DISTINCT FROM OLD.channel OR
       NEW.created_at IS DISTINCT FROM OLD.created_at OR OLD.state = 'archived' OR
       NEW.state IS DISTINCT FROM OLD.state OR NEW.version <> OLD.version + 1 OR NOT EXISTS (
           SELECT 1 FROM communication_channel_catalogue_history h
           WHERE h.catalogue_id = OLD.id AND h.version = NEW.version AND h.action = 'metadata_edit'
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'channel' = NEW.channel
             AND h.snapshot->>'state' = NEW.state AND (h.snapshot->'metadata') = NEW.metadata
             AND h.snapshot->>'version' = NEW.version::text
       ) THEN RAISE EXCEPTION 'Invalid communication catalogue edit or missing history'; END IF;
    RETURN NEW;
END $$;
SQL);
    }
};
