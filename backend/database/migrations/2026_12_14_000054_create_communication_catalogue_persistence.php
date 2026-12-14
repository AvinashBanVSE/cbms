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
        Schema::create('communication_channel_catalogues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('channel', 32)->unique();
            $table->string('state', 10)->default('draft');
            $table->jsonb('metadata');
            $table->unsignedBigInteger('version')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
        });

        Schema::create('communication_channel_catalogue_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('catalogue_id');
            $table->unsignedBigInteger('version');
            $table->string('action', 30);
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('communication_channel_catalogues')->restrictOnDelete();
            $table->unique(['catalogue_id', 'version'], 'communication_catalogue_history_version');
        });

        Schema::create('communication_channel_contract_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('catalogue_id');
            $table->unsignedBigInteger('version');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('state', 10)->default('draft');
            $table->jsonb('contract');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('communication_channel_catalogues')->restrictOnDelete();
            $table->unique(['catalogue_id', 'version'], 'communication_contract_version_identity');
            $table->unique(['catalogue_id', 'version', 'revision'], 'communication_contract_revision_identity');
        });

        Schema::create('communication_channel_contract_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('contract_version_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 30);
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('contract_version_id')->references('id')->on('communication_channel_contract_versions')->restrictOnDelete();
            $table->unique(['contract_version_id', 'revision'], 'communication_contract_history_revision');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_channel_catalogues ADD CONSTRAINT communication_catalogue_shape CHECK (
    channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push') AND
    state IN ('draft', 'active', 'inactive', 'archived') AND version > 0 AND
    jsonb_typeof(metadata) = 'object' AND
    NOT (metadata ?| ARRAY['endpoint', 'secret', 'credential', 'token', 'password', 'webhook']) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_channel_catalogue_history ADD CONSTRAINT communication_catalogue_history_shape CHECK (
    action IN ('registered', 'metadata_edit') AND version > 0 AND
    to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE communication_channel_contract_versions ADD CONSTRAINT communication_contract_version_shape CHECK (
    state IN ('draft', 'published', 'discarded') AND version > 0 AND revision > 0 AND
    jsonb_typeof(contract) = 'object' AND
    NOT (contract ?| ARRAY['endpoint', 'secret', 'credential', 'token', 'password', 'webhook']) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_channel_contract_history ADD CONSTRAINT communication_contract_history_shape CHECK (
    action IN ('created', 'modified', 'discarded') AND revision > 0 AND
    to_state IN ('draft', 'published', 'discarded') AND
    (from_state IS NULL OR from_state IN ('draft', 'published', 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_catalogues ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_channel_catalogue_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_channel_contract_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_channel_contract_history ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_communication_catalogue_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Communication catalogue history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_catalogue_history_immutable BEFORE UPDATE OR DELETE
    ON communication_channel_catalogue_history FOR EACH ROW EXECUTE FUNCTION cbms_communication_catalogue_history_guard();
CREATE TRIGGER communication_catalogue_history_no_truncate BEFORE TRUNCATE
    ON communication_channel_catalogue_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_catalogue_history_guard();

CREATE FUNCTION cbms_communication_catalogue_guard() RETURNS trigger LANGUAGE plpgsql AS $$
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
CREATE TRIGGER communication_catalogue_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_channel_catalogues FOR EACH ROW EXECUTE FUNCTION cbms_communication_catalogue_guard();

CREATE FUNCTION cbms_communication_contract_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Communication contract history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_contract_history_immutable BEFORE UPDATE OR DELETE
    ON communication_channel_contract_history FOR EACH ROW EXECUTE FUNCTION cbms_communication_contract_history_guard();
CREATE TRIGGER communication_contract_history_no_truncate BEFORE TRUNCATE
    ON communication_channel_contract_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_contract_history_guard();

CREATE FUNCTION cbms_communication_contract_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Communication contract version identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN
            RAISE EXCEPTION 'Communication contract version begins in Draft';
        END IF;
        RETURN NEW;
    END IF;
    expected_action := CASE WHEN NEW.state = 'discarded' THEN 'discarded' ELSE 'modified' END;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.catalogue_id IS DISTINCT FROM OLD.catalogue_id OR
       NEW.version IS DISTINCT FROM OLD.version OR OLD.state <> 'draft' OR
       (NEW.state <> OLD.state AND NEW.state <> 'discarded') OR NEW.revision <> OLD.revision + 1 OR NOT EXISTS (
           SELECT 1 FROM communication_channel_contract_history h
           WHERE h.contract_version_id = OLD.id AND h.revision = NEW.revision AND h.action = expected_action
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'catalogue_id' = NEW.catalogue_id::text
             AND h.snapshot->>'version' = NEW.version::text AND h.snapshot->>'revision' = NEW.revision::text
             AND h.snapshot->>'state' = NEW.state AND (h.snapshot->'contract') = NEW.contract
       ) THEN RAISE EXCEPTION 'Invalid communication contract transition or missing history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_contract_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_channel_contract_versions FOR EACH ROW EXECUTE FUNCTION cbms_communication_contract_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_contract_guard ON communication_channel_contract_versions;
DROP FUNCTION IF EXISTS cbms_communication_contract_guard();
DROP TRIGGER IF EXISTS communication_contract_history_no_truncate ON communication_channel_contract_history;
DROP TRIGGER IF EXISTS communication_contract_history_immutable ON communication_channel_contract_history;
DROP FUNCTION IF EXISTS cbms_communication_contract_history_guard();
DROP TRIGGER IF EXISTS communication_catalogue_guard ON communication_channel_catalogues;
DROP FUNCTION IF EXISTS cbms_communication_catalogue_guard();
DROP TRIGGER IF EXISTS communication_catalogue_history_no_truncate ON communication_channel_catalogue_history;
DROP TRIGGER IF EXISTS communication_catalogue_history_immutable ON communication_channel_catalogue_history;
DROP FUNCTION IF EXISTS cbms_communication_catalogue_history_guard();
SQL);
        Schema::dropIfExists('communication_channel_contract_history');
        Schema::dropIfExists('communication_channel_contract_versions');
        Schema::dropIfExists('communication_channel_catalogue_history');
        Schema::dropIfExists('communication_channel_catalogues');
    }
};
