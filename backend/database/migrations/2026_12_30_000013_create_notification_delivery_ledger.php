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
        Schema::create('communication_notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('source_occurrence_id')->nullable();
            $table->uuid('policy_version_id')->nullable();
            $table->string('recipient_reference', 150);
            $table->string('purpose', 100);
            $table->string('channel', 50);
            $table->string('state', 20)->default('pending');
            $table->string('idempotency_key', 200)->unique();
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('suppression_reason', 150)->nullable();
            $table->string('claimed_by', 150)->nullable();
            $table->timestampTz('claimed_until', 6)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('valid_until', 6)->nullable();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['state', 'claimed_until']);
        });
        Schema::create('communication_notification_delivery_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('delivery_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('delivery_id')->references('id')->on('communication_notification_deliveries')->restrictOnDelete();
            $table->unique(['delivery_id', 'revision']);
        });
        Schema::create('communication_notification_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('delivery_id');
            $table->unsignedBigInteger('sequence');
            $table->string('state', 20)->default('prepared');
            $table->string('outcome', 40)->nullable();
            $table->string('route_reference', 150)->nullable();
            $table->unsignedBigInteger('route_version')->nullable();
            $table->string('connection_reference', 150)->nullable();
            $table->unsignedBigInteger('connection_version')->nullable();
            $table->unsignedBigInteger('credential_generation')->nullable();
            $table->string('idempotency_key', 220)->unique();
            $table->string('attempt_reference', 180)->unique();
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('delivery_id')->references('id')->on('communication_notification_deliveries')->restrictOnDelete();
            $table->unique(['delivery_id', 'sequence']);
        });
        Schema::create('communication_notification_delivery_attempt_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attempt_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            // Keep these names explicit: PostgreSQL truncates generated names at 63 bytes,
            // which otherwise makes this foreign key and unique constraint collide.
            $table->foreign('attempt_id', 'comm_notification_attempt_history_attempt_fk')
                ->references('id')->on('communication_notification_delivery_attempts')->restrictOnDelete();
            $table->unique(['attempt_id', 'revision'], 'comm_notification_attempt_history_attempt_revision_uq');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_deliveries ADD CONSTRAINT communication_notification_delivery_shape CHECK (
    state IN ('pending','processing','awaiting_evidence','completed','suppressed','cancelled','expired','failed') AND
    revision > 0 AND length(btrim(recipient_reference)) > 0 AND length(btrim(purpose)) > 0 AND
    length(btrim(channel)) > 0 AND length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_delivery_attempts ADD CONSTRAINT communication_notification_attempt_shape CHECK (
    sequence > 0 AND state IN ('prepared','dispatching','awaiting_evidence','closed','cancelled') AND revision > 0 AND
    (outcome IS NULL OR outcome IN ('not_dispatched','confirmed_rejected','confirmed_non_delivery',
        'confirmed_delivered','accepted_without_confirmation','internally_persisted')) AND
    ((route_reference IS NULL AND route_version IS NULL AND connection_reference IS NULL AND connection_version IS NULL AND credential_generation IS NULL) OR
     (route_reference IS NOT NULL AND route_version > 0 AND connection_reference IS NOT NULL AND connection_version > 0 AND credential_generation >= 0)) AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(attempt_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_delivery_history ADD CONSTRAINT communication_notification_delivery_history_shape CHECK (
    revision > 0 AND to_state IN ('pending','processing','awaiting_evidence','completed','suppressed','cancelled','expired','failed') AND
    (from_state IS NULL OR from_state IN ('pending','processing','awaiting_evidence','completed','suppressed','cancelled','expired','failed')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_delivery_attempt_history ADD CONSTRAINT communication_notification_attempt_history_shape CHECK (
    revision > 0 AND to_state IN ('prepared','dispatching','awaiting_evidence','closed','cancelled') AND
    (from_state IS NULL OR from_state IN ('prepared','dispatching','awaiting_evidence','closed','cancelled')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_notification_delivery_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification delivery history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_delivery_history_immutable BEFORE UPDATE OR DELETE ON communication_notification_delivery_history
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_delivery_history_guard();
CREATE TRIGGER communication_notification_delivery_attempt_history_immutable BEFORE UPDATE OR DELETE ON communication_notification_delivery_attempt_history
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_delivery_history_guard();
CREATE TRIGGER communication_notification_delivery_history_no_truncate BEFORE TRUNCATE ON communication_notification_delivery_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_delivery_history_guard();
CREATE TRIGGER communication_notification_delivery_attempt_history_no_truncate BEFORE TRUNCATE ON communication_notification_delivery_attempt_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_delivery_history_guard();
ALTER TABLE communication_notification_deliveries ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_delivery_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_delivery_attempts ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_delivery_attempt_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_delivery_attempt_history_no_truncate ON communication_notification_delivery_attempt_history;
DROP TRIGGER IF EXISTS communication_notification_delivery_history_no_truncate ON communication_notification_delivery_history;
DROP TRIGGER IF EXISTS communication_notification_delivery_attempt_history_immutable ON communication_notification_delivery_attempt_history;
DROP TRIGGER IF EXISTS communication_notification_delivery_history_immutable ON communication_notification_delivery_history;
DROP FUNCTION IF EXISTS cbms_notification_delivery_history_guard();
SQL);
        Schema::dropIfExists('communication_notification_delivery_attempt_history');
        Schema::dropIfExists('communication_notification_delivery_attempts');
        Schema::dropIfExists('communication_notification_delivery_history');
        Schema::dropIfExists('communication_notification_deliveries');
    }
};
