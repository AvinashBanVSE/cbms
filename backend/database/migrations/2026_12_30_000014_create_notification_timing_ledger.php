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
        Schema::create('communication_notification_schedule_occurrences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_version_id');
            $table->string('idempotency_key', 200)->unique();
            $table->timestampTz('scheduled_for', 6);
            $table->timestampTz('eligible_from', 6)->nullable();
            $table->timestampTz('valid_until', 6)->nullable();
            $table->string('state', 20)->default('pending');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('claimed_by', 150)->nullable();
            $table->timestampTz('claimed_until', 6)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['state', 'scheduled_for']);
            $table->index(['state', 'claimed_until']);
        });
        Schema::create('communication_notification_schedule_occurrence_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('occurrence_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            // Keep these names explicit: PostgreSQL truncates generated names at 63 bytes,
            // which otherwise makes this foreign key and unique constraint collide.
            $table->foreign('occurrence_id', 'comm_notification_occurrence_history_occurrence_fk')
                ->references('id')->on('communication_notification_schedule_occurrences')->restrictOnDelete();
            $table->unique(['occurrence_id', 'revision'], 'comm_notification_occurrence_history_occurrence_revision_uq');
        });
        Schema::create('communication_notification_intents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('occurrence_id');
            $table->uuid('policy_version_id');
            $table->string('purpose', 100);
            $table->string('idempotency_key', 200)->unique();
            $table->string('state', 20)->default('pending');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('claimed_by', 150)->nullable();
            $table->timestampTz('claimed_until', 6)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('occurrence_id')->references('id')
                ->on('communication_notification_schedule_occurrences')->restrictOnDelete();
            $table->unique(['occurrence_id', 'purpose']);
            $table->index(['state', 'claimed_until']);
        });
        Schema::create('communication_notification_intent_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('intent_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('intent_id')->references('id')
                ->on('communication_notification_intents')->restrictOnDelete();
            $table->unique(['intent_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_schedule_occurrences ADD CONSTRAINT communication_notification_occurrence_shape CHECK (
    state IN ('pending','processing','completed','skipped','cancelled','expired','failed') AND revision > 0 AND
    length(btrim(idempotency_key)) > 0 AND scheduled_for IS NOT NULL AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0 AND (valid_until IS NULL OR valid_until > scheduled_for)
);
ALTER TABLE communication_notification_schedule_occurrence_history ADD CONSTRAINT communication_notification_occurrence_history_shape CHECK (
    revision > 0 AND to_state IN ('pending','processing','completed','skipped','cancelled','expired','failed') AND
    (from_state IS NULL OR from_state IN ('pending','processing','completed','skipped','cancelled','expired','failed')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_intents ADD CONSTRAINT communication_notification_intent_shape CHECK (
    state IN ('pending','processing','completed','suppressed','cancelled','expired','failed') AND revision > 0 AND
    length(btrim(purpose)) > 0 AND length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_intent_history ADD CONSTRAINT communication_notification_intent_history_shape CHECK (
    revision > 0 AND to_state IN ('pending','processing','completed','suppressed','cancelled','expired','failed') AND
    (from_state IS NULL OR from_state IN ('pending','processing','completed','suppressed','cancelled','expired','failed')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_notification_timing_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification timing history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_occurrence_history_immutable BEFORE UPDATE OR DELETE ON communication_notification_schedule_occurrence_history
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_timing_history_guard();
CREATE TRIGGER communication_notification_occurrence_history_no_truncate BEFORE TRUNCATE ON communication_notification_schedule_occurrence_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_timing_history_guard();
CREATE TRIGGER communication_notification_intent_history_immutable BEFORE UPDATE OR DELETE ON communication_notification_intent_history
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_timing_history_guard();
CREATE TRIGGER communication_notification_intent_history_no_truncate BEFORE TRUNCATE ON communication_notification_intent_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_timing_history_guard();
ALTER TABLE communication_notification_schedule_occurrences ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_schedule_occurrence_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_intents ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_intent_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_intent_history_no_truncate ON communication_notification_intent_history;
DROP TRIGGER IF EXISTS communication_notification_intent_history_immutable ON communication_notification_intent_history;
DROP TRIGGER IF EXISTS communication_notification_occurrence_history_no_truncate ON communication_notification_schedule_occurrence_history;
DROP TRIGGER IF EXISTS communication_notification_occurrence_history_immutable ON communication_notification_schedule_occurrence_history;
DROP FUNCTION IF EXISTS cbms_notification_timing_history_guard();
SQL);
        Schema::dropIfExists('communication_notification_intent_history');
        Schema::dropIfExists('communication_notification_intents');
        Schema::dropIfExists('communication_notification_schedule_occurrence_history');
        Schema::dropIfExists('communication_notification_schedule_occurrences');
    }
};
