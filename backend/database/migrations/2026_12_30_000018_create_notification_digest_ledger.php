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
        Schema::create('communication_notification_digest_collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('occurrence_id');
            $table->uuid('policy_version_id');
            $table->string('recipient_reference', 150);
            $table->timestampTz('window_start', 6);
            $table->timestampTz('window_end', 6);
            $table->string('idempotency_key', 200)->unique();
            $table->string('state', 20)->default('open');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['state', 'window_end']);
        });
        Schema::create('communication_notification_digest_collection_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('collection_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            // Keep these names explicit: PostgreSQL truncates generated names at 63 bytes,
            // which otherwise makes this foreign key and unique constraint collide.
            $table->foreign('collection_id', 'comm_notification_digest_history_collection_fk')
                ->references('id')->on('communication_notification_digest_collections')->restrictOnDelete();
            $table->unique(['collection_id', 'revision'], 'comm_notification_digest_history_collection_revision_uq');
        });
        Schema::create('communication_notification_digest_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('collection_id');
            $table->uuid('event_occurrence_id');
            $table->string('item_reference', 200);
            $table->string('membership_key', 200);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('added_at', 6);
            $table->foreign('collection_id')->references('id')
                ->on('communication_notification_digest_collections')->restrictOnDelete();
            $table->unique(['collection_id', 'membership_key']);
            $table->index(['collection_id', 'event_occurrence_id']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_digest_collections ADD CONSTRAINT communication_notification_digest_collection_shape CHECK (
    state IN ('open','closed','cancelled') AND revision > 0 AND window_end > window_start AND
    length(btrim(recipient_reference)) > 0 AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_digest_collection_history ADD CONSTRAINT communication_notification_digest_history_shape CHECK (
    revision > 0 AND to_state IN ('open','closed','cancelled') AND
    (from_state IS NULL OR from_state IN ('open','closed','cancelled')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_digest_items ADD CONSTRAINT communication_notification_digest_item_shape CHECK (
    length(btrim(item_reference)) > 0 AND length(btrim(membership_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_notification_digest_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification digest history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_digest_history_immutable BEFORE UPDATE OR DELETE ON communication_notification_digest_collection_history
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_digest_history_guard();
CREATE TRIGGER communication_notification_digest_history_no_truncate BEFORE TRUNCATE ON communication_notification_digest_collection_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_digest_history_guard();
CREATE FUNCTION cbms_notification_digest_item_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification digest membership is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_digest_items_immutable BEFORE UPDATE OR DELETE ON communication_notification_digest_items
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_digest_item_guard();
CREATE TRIGGER communication_notification_digest_items_no_truncate BEFORE TRUNCATE ON communication_notification_digest_items
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_digest_item_guard();
ALTER TABLE communication_notification_digest_collections ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_digest_collection_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_digest_items ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_digest_items_no_truncate ON communication_notification_digest_items;
DROP TRIGGER IF EXISTS communication_notification_digest_items_immutable ON communication_notification_digest_items;
DROP FUNCTION IF EXISTS cbms_notification_digest_item_guard();
DROP TRIGGER IF EXISTS communication_notification_digest_history_no_truncate ON communication_notification_digest_collection_history;
DROP TRIGGER IF EXISTS communication_notification_digest_history_immutable ON communication_notification_digest_collection_history;
DROP FUNCTION IF EXISTS cbms_notification_digest_history_guard();
SQL);
        Schema::dropIfExists('communication_notification_digest_items');
        Schema::dropIfExists('communication_notification_digest_collection_history');
        Schema::dropIfExists('communication_notification_digest_collections');
    }
};
