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
        Schema::create('support_ticket_participants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->string('participant_reference', 150);
            $table->string('participant_role', 100);
            $table->string('scope_reference', 150);
            $table->string('purpose', 100);
            $table->string('classification', 20);
            $table->timestampTz('granted_at', 6);
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('updated_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'participant_reference', 'purpose']);
        });
        Schema::create('support_ticket_participant_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('participant_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('participant_id')->references('id')->on('support_ticket_participants')->restrictOnDelete();
            $table->unique(['participant_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
CREATE UNIQUE INDEX support_ticket_current_participant_purpose
    ON support_ticket_participants (ticket_id, participant_reference, purpose)
    WHERE revoked_at IS NULL;
ALTER TABLE support_ticket_participants ADD CONSTRAINT support_ticket_participant_shape CHECK (
    length(btrim(participant_reference)) > 0 AND length(btrim(participant_role)) > 0 AND
    length(btrim(scope_reference)) > 0 AND length(btrim(purpose)) > 0 AND
    classification IN ('normal','sensitive') AND granted_at IS NOT NULL AND
    (revoked_at IS NULL OR revoked_at >= granted_at) AND revision > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE support_ticket_participant_history ADD CONSTRAINT support_ticket_participant_history_shape CHECK (
    revision > 0 AND action IN ('granted','revoked') AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_ticket_participant_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support participant history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_participant_history_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_participant_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_ticket_participant_history_guard();
CREATE TRIGGER support_ticket_participant_history_no_truncate
    BEFORE TRUNCATE ON support_ticket_participant_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_ticket_participant_history_guard();
ALTER TABLE support_ticket_participants ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_ticket_participant_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_participant_history_no_truncate ON support_ticket_participant_history;
DROP TRIGGER IF EXISTS support_ticket_participant_history_immutable ON support_ticket_participant_history;
DROP FUNCTION IF EXISTS cbms_support_ticket_participant_history_guard();
DROP INDEX IF EXISTS support_ticket_current_participant_purpose;
SQL);
        Schema::dropIfExists('support_ticket_participant_history');
        Schema::dropIfExists('support_ticket_participants');
    }
};
