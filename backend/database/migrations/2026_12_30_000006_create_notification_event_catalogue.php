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
        Schema::create('communication_event_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 100)->unique();
            $table->string('friendly_name', 150);
            $table->string('description', 500);
            $table->jsonb('definition');
            $table->string('state', 10)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
        });

        Schema::create('communication_event_definition_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_definition_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('event_definition_id')->references('id')->on('communication_event_definitions')->restrictOnDelete();
            $table->unique(['event_definition_id', 'revision'], 'communication_event_definition_history_revision');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_event_definitions ADD CONSTRAINT communication_event_definition_shape CHECK (
    code ~ '^[a-z][a-z0-9_.-]{0,99}$' AND length(btrim(friendly_name)) BETWEEN 1 AND 150 AND
    length(btrim(description)) BETWEEN 1 AND 500 AND state IN ('draft', 'active', 'inactive', 'archived') AND
    revision > 0 AND jsonb_typeof(definition) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_event_definition_history ADD CONSTRAINT communication_event_definition_history_shape CHECK (
    action IN ('registered', 'edited', 'activated', 'deactivated', 'archived') AND revision > 0 AND to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE FUNCTION cbms_communication_event_definition_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification event definition history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_event_definition_history_immutable
    BEFORE UPDATE OR DELETE ON communication_event_definition_history
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_event_definition_history_guard();
CREATE TRIGGER communication_event_definition_history_no_truncate
    BEFORE TRUNCATE ON communication_event_definition_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_event_definition_history_guard();

CREATE FUNCTION cbms_communication_event_definition_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Notification event definition identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN
            RAISE EXCEPTION 'Notification event definition begins in Draft';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.code IS DISTINCT FROM OLD.code OR
       NEW.definition IS DISTINCT FROM OLD.definition OR NEW.created_at IS DISTINCT FROM OLD.created_at OR
       NEW.revision <> OLD.revision + 1 OR
       (NEW.state = OLD.state AND OLD.state <> 'draft') OR
       (NEW.state IS DISTINCT FROM OLD.state AND NOT (
           (OLD.state = 'draft' AND NEW.state IN ('active', 'archived')) OR
           (OLD.state = 'active' AND NEW.state IN ('inactive', 'archived')) OR
           (OLD.state = 'inactive' AND NEW.state IN ('active', 'archived'))
       )) OR
       (NEW.state IS DISTINCT FROM OLD.state AND
        (NEW.friendly_name IS DISTINCT FROM OLD.friendly_name OR NEW.description IS DISTINCT FROM OLD.description)) OR
       NOT EXISTS (
           SELECT 1 FROM communication_event_definition_history h
           WHERE h.event_definition_id = OLD.id AND h.revision = NEW.revision
             AND h.action = CASE WHEN NEW.state = OLD.state THEN 'edited'
                 WHEN NEW.state = 'active' THEN 'activated'
                 WHEN NEW.state = 'inactive' THEN 'deactivated'
                 WHEN NEW.state = 'archived' THEN 'archived' ELSE '' END
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'code' = NEW.code
             AND h.snapshot->>'friendly_name' = NEW.friendly_name AND h.snapshot->>'description' = NEW.description
             AND (h.snapshot->'definition') = NEW.definition AND h.snapshot->>'state' = NEW.state
             AND h.snapshot->>'revision' = NEW.revision::text
       ) THEN RAISE EXCEPTION 'Invalid notification event definition change or missing history';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_event_definition_guard
    BEFORE INSERT OR UPDATE OR DELETE ON communication_event_definitions
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_event_definition_guard();

ALTER TABLE communication_event_definitions ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_event_definition_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_event_definition_guard ON communication_event_definitions;
DROP FUNCTION IF EXISTS cbms_communication_event_definition_guard();
DROP TRIGGER IF EXISTS communication_event_definition_history_no_truncate ON communication_event_definition_history;
DROP TRIGGER IF EXISTS communication_event_definition_history_immutable ON communication_event_definition_history;
DROP FUNCTION IF EXISTS cbms_communication_event_definition_history_guard();
SQL);
        Schema::dropIfExists('communication_event_definition_history');
        Schema::dropIfExists('communication_event_definitions');
    }
};
