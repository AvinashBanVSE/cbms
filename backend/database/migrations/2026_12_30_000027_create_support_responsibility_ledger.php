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
        Schema::create('support_ticket_responsibilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('ticket_revision');
            $table->string('assignment_reference', 80)->unique();
            $table->string('desk_reference', 150);
            $table->string('queue_reference', 150);
            $table->string('agent_reference', 150)->nullable();
            $table->timestampTz('started_at', 6);
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'started_at']);
        });
        Schema::create('support_ticket_responsibility_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('responsibility_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('responsibility_id')->references('id')->on('support_ticket_responsibilities')->restrictOnDelete();
            $table->unique(['responsibility_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
CREATE UNIQUE INDEX support_ticket_one_current_responsibility
    ON support_ticket_responsibilities (ticket_id) WHERE ended_at IS NULL;
ALTER TABLE support_ticket_responsibilities ADD CONSTRAINT support_ticket_responsibility_shape CHECK (
    ticket_revision > 0 AND length(btrim(assignment_reference)) > 0 AND length(btrim(desk_reference)) > 0 AND
    length(btrim(queue_reference)) > 0 AND (agent_reference IS NULL OR length(btrim(agent_reference)) > 0) AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    (ended_at IS NULL OR ended_at >= started_at)
);
ALTER TABLE support_ticket_responsibility_history ADD CONSTRAINT support_ticket_responsibility_history_shape CHECK (
    revision > 0 AND action IN ('assigned','ended') AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_ticket_responsibility_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support responsibility history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_responsibility_history_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_responsibility_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_ticket_responsibility_history_guard();
CREATE TRIGGER support_ticket_responsibility_history_no_truncate
    BEFORE TRUNCATE ON support_ticket_responsibility_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_ticket_responsibility_history_guard();
ALTER TABLE support_ticket_responsibilities ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_ticket_responsibility_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_responsibility_history_no_truncate ON support_ticket_responsibility_history;
DROP TRIGGER IF EXISTS support_ticket_responsibility_history_immutable ON support_ticket_responsibility_history;
DROP FUNCTION IF EXISTS cbms_support_ticket_responsibility_history_guard();
DROP INDEX IF EXISTS support_ticket_one_current_responsibility;
SQL);
        Schema::dropIfExists('support_ticket_responsibility_history');
        Schema::dropIfExists('support_ticket_responsibilities');
    }
};
