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
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('ticket_reference', 80)->unique();
            $table->string('ticket_type', 40);
            $table->text('subject');
            $table->text('description');
            $table->string('requester_reference', 150);
            $table->string('account_context_reference', 150);
            $table->string('scope_reference', 150);
            $table->string('affected_entity_reference', 150);
            $table->string('original_provider_reference', 150);
            $table->string('current_provider_reference', 150);
            $table->string('state', 30)->default('submitted');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['state', 'updated_at']);
        });
        Schema::create('support_ticket_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->unique(['ticket_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_tickets ADD CONSTRAINT support_ticket_shape CHECK (
    ticket_type IN ('incident','service_request','question','complaint','feature_request','security_incident') AND
    state IN ('submitted','in_progress','awaiting_customer','awaiting_external','resolved','closed','cancelled','rejected') AND
    revision > 0 AND length(btrim(ticket_reference)) > 0 AND length(btrim(subject)) > 0 AND
    length(btrim(description)) > 0 AND length(btrim(requester_reference)) > 0 AND
    length(btrim(account_context_reference)) > 0 AND length(btrim(scope_reference)) > 0 AND
    length(btrim(affected_entity_reference)) > 0 AND length(btrim(original_provider_reference)) > 0 AND
    length(btrim(current_provider_reference)) > 0 AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_ticket_history ADD CONSTRAINT support_ticket_history_shape CHECK (
    revision > 0 AND to_state IN ('submitted','in_progress','awaiting_customer','awaiting_external','resolved','closed','cancelled','rejected') AND
    (from_state IS NULL OR from_state IN ('submitted','in_progress','awaiting_customer','awaiting_external','resolved','closed','cancelled','rejected')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_ticket_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support ticket history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_history_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_ticket_history_guard();
CREATE TRIGGER support_ticket_history_no_truncate
    BEFORE TRUNCATE ON support_ticket_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_ticket_history_guard();
ALTER TABLE support_tickets ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_ticket_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_history_no_truncate ON support_ticket_history;
DROP TRIGGER IF EXISTS support_ticket_history_immutable ON support_ticket_history;
DROP FUNCTION IF EXISTS cbms_support_ticket_history_guard();
SQL);
        Schema::dropIfExists('support_ticket_history');
        Schema::dropIfExists('support_tickets');
    }
};
