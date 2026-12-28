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
        Schema::create('support_escalations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('escalation_reference', 80)->unique();
            $table->uuid('source_ticket_id');
            $table->string('purpose', 30);
            $table->string('sender_reference', 150);
            $table->string('receiving_desk_reference', 150);
            $table->jsonb('authorized_payload');
            $table->string('state', 30)->default('pending');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('source_ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['source_ticket_id', 'state']);
        });
        Schema::create('support_escalation_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('escalation_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('escalation_id')->references('id')->on('support_escalations')->restrictOnDelete();
            $table->unique(['escalation_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_escalations ADD CONSTRAINT support_escalation_shape CHECK (
    length(btrim(escalation_reference)) > 0 AND
    purpose IN ('functional','hierarchical','provider','security') AND
    length(btrim(sender_reference)) > 0 AND length(btrim(receiving_desk_reference)) > 0 AND
    jsonb_typeof(authorized_payload) = 'object' AND
    state IN ('pending','accepted','rejected','withdrawn','completed') AND revision > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE support_escalation_history ADD CONSTRAINT support_escalation_history_shape CHECK (
    revision > 0 AND to_state IN ('pending','accepted','rejected','withdrawn','completed') AND
    (from_state IS NULL OR from_state IN ('pending','accepted','rejected','withdrawn','completed')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_escalation_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support escalation history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_escalation_history_immutable
    BEFORE UPDATE OR DELETE ON support_escalation_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_escalation_history_guard();
CREATE TRIGGER support_escalation_history_no_truncate
    BEFORE TRUNCATE ON support_escalation_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_escalation_history_guard();
ALTER TABLE support_escalations ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_escalation_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_escalation_history_no_truncate ON support_escalation_history;
DROP TRIGGER IF EXISTS support_escalation_history_immutable ON support_escalation_history;
DROP FUNCTION IF EXISTS cbms_support_escalation_history_guard();
SQL);
        Schema::dropIfExists('support_escalation_history');
        Schema::dropIfExists('support_escalations');
    }
};
