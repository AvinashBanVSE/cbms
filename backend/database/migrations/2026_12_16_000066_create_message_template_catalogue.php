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
        Schema::create('communication_message_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('namespace', 100);
            $table->string('code', 100);
            $table->string('friendly_name', 150);
            $table->string('description', 500);
            $table->jsonb('applicability');
            $table->string('state', 10)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['namespace', 'code'], 'communication_message_template_code');
        });

        Schema::create('communication_message_template_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('template_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('template_id')->references('id')->on('communication_message_templates')->restrictOnDelete();
            $table->unique(['template_id', 'revision'], 'communication_message_template_history_revision');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_message_templates ADD CONSTRAINT communication_message_template_shape CHECK (
    namespace ~ '^[a-z][a-z0-9_.-]{0,99}$' AND code ~ '^[a-z][a-z0-9_.-]{0,99}$' AND
    length(btrim(friendly_name)) BETWEEN 1 AND 150 AND length(btrim(description)) BETWEEN 1 AND 500 AND
    state IN ('draft', 'active', 'inactive', 'archived') AND revision > 0 AND
    jsonb_typeof(applicability) = 'object' AND NOT cbms_communication_contains_protected_key(applicability) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_message_template_history ADD CONSTRAINT communication_message_template_history_shape CHECK (
    action IN ('registered', 'edited', 'activated', 'deactivated', 'archived') AND revision > 0 AND
    to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE FUNCTION cbms_message_template_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Message template history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_message_template_history_immutable
    BEFORE UPDATE OR DELETE ON communication_message_template_history
    FOR EACH ROW EXECUTE FUNCTION cbms_message_template_history_guard();
CREATE TRIGGER communication_message_template_history_no_truncate
    BEFORE TRUNCATE ON communication_message_template_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_message_template_history_guard();

CREATE FUNCTION cbms_message_template_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Message template identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN
            RAISE EXCEPTION 'Logical message template begins in Draft';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.state = OLD.state THEN
        IF OLD.state <> 'draft' THEN RAISE EXCEPTION 'Message template metadata is editable only while Draft'; END IF;
        expected_action := 'edited';
    ELSE
        expected_action := CASE NEW.state
            WHEN 'active' THEN 'activated'
            WHEN 'inactive' THEN 'deactivated'
            WHEN 'archived' THEN 'archived'
            ELSE ''
        END;
        IF NOT ((OLD.state = 'draft' AND NEW.state IN ('active', 'archived')) OR
                (OLD.state = 'active' AND NEW.state IN ('inactive', 'archived')) OR
                (OLD.state = 'inactive' AND NEW.state IN ('active', 'archived'))) THEN
            RAISE EXCEPTION 'Invalid logical message template lifecycle transition';
        END IF;
        IF NEW.namespace IS DISTINCT FROM OLD.namespace OR NEW.code IS DISTINCT FROM OLD.code OR
           NEW.friendly_name IS DISTINCT FROM OLD.friendly_name OR NEW.description IS DISTINCT FROM OLD.description OR
           NEW.applicability IS DISTINCT FROM OLD.applicability THEN
            RAISE EXCEPTION 'Lifecycle transition cannot edit message template metadata';
        END IF;
    END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.created_at IS DISTINCT FROM OLD.created_at OR
       NEW.revision <> OLD.revision + 1 OR NOT EXISTS (
           SELECT 1 FROM communication_message_template_history h
           WHERE h.template_id = OLD.id AND h.revision = NEW.revision AND h.action = expected_action
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'namespace' = NEW.namespace
             AND h.snapshot->>'code' = NEW.code AND h.snapshot->>'friendly_name' = NEW.friendly_name
             AND h.snapshot->>'description' = NEW.description AND (h.snapshot->'applicability') = NEW.applicability
             AND h.snapshot->>'state' = NEW.state AND h.snapshot->>'revision' = NEW.revision::text
       ) THEN RAISE EXCEPTION 'Invalid message template change or missing history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_message_template_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_message_templates FOR EACH ROW EXECUTE FUNCTION cbms_message_template_guard();

ALTER TABLE communication_message_templates ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_message_template_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_message_template_guard ON communication_message_templates;
DROP FUNCTION IF EXISTS cbms_message_template_guard();
DROP TRIGGER IF EXISTS communication_message_template_history_no_truncate ON communication_message_template_history;
DROP TRIGGER IF EXISTS communication_message_template_history_immutable ON communication_message_template_history;
DROP FUNCTION IF EXISTS cbms_message_template_history_guard();
SQL);
        Schema::dropIfExists('communication_message_template_history');
        Schema::dropIfExists('communication_message_templates');
    }
};
