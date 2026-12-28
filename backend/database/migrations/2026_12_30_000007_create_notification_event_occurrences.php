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
        Schema::create('communication_event_occurrences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('definition_id');
            $table->unsignedBigInteger('definition_revision');
            $table->string('code', 100);
            $table->string('source', 100);
            $table->string('producer', 100);
            $table->string('purpose', 100);
            $table->jsonb('context');
            $table->jsonb('payload');
            $table->timestampTz('occurred_at', 6);
            $table->string('outcome', 10);
            $table->string('related_record_reference', 150)->nullable();
            $table->string('correlation_reference', 150)->nullable();
            $table->string('causation_reference', 150)->nullable();
            $table->string('operation_reference', 150)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('definition_id')->references('id')->on('communication_event_definitions')->restrictOnDelete();
            $table->unique(['id', 'definition_id', 'definition_revision'], 'communication_event_occurrence_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_event_occurrences ADD CONSTRAINT communication_event_occurrence_shape CHECK (
    definition_revision > 0 AND length(btrim(code)) > 0 AND length(btrim(source)) > 0 AND
    length(btrim(producer)) > 0 AND length(btrim(purpose)) > 0 AND outcome IN ('success', 'failure') AND
    jsonb_typeof(context) = 'object' AND jsonb_typeof(payload) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_communication_event_occurrence_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification event occurrences are immutable'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_event_occurrence_immutable
    BEFORE UPDATE OR DELETE ON communication_event_occurrences
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_event_occurrence_guard();
CREATE TRIGGER communication_event_occurrence_no_truncate
    BEFORE TRUNCATE ON communication_event_occurrences
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_event_occurrence_guard();
ALTER TABLE communication_event_occurrences ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_event_occurrence_no_truncate ON communication_event_occurrences;
DROP TRIGGER IF EXISTS communication_event_occurrence_immutable ON communication_event_occurrences;
DROP FUNCTION IF EXISTS cbms_communication_event_occurrence_guard();
SQL);
        Schema::dropIfExists('communication_event_occurrences');
    }
};
