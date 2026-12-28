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
        Schema::create('support_ticket_feedback', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('ticket_revision');
            $table->string('respondent_reference', 150);
            $table->unsignedSmallInteger('rating');
            $table->text('comment')->nullable();
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->unique('ticket_id');
        });
        Schema::create('support_ticket_feedback_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('feedback_id');
            $table->unsignedBigInteger('revision');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('feedback_id')->references('id')->on('support_ticket_feedback')->restrictOnDelete();
            $table->unique(['feedback_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_ticket_feedback ADD CONSTRAINT support_ticket_feedback_shape CHECK (
    ticket_revision > 0 AND length(btrim(respondent_reference)) > 0 AND rating BETWEEN 1 AND 5 AND
    length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_ticket_feedback_history ADD CONSTRAINT support_ticket_feedback_history_shape CHECK (
    revision > 0 AND jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_feedback_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support feedback history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_feedback_history_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_feedback_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_feedback_history_guard();
CREATE TRIGGER support_ticket_feedback_history_no_truncate
    BEFORE TRUNCATE ON support_ticket_feedback_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_feedback_history_guard();
ALTER TABLE support_ticket_feedback ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_ticket_feedback_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_feedback_history_no_truncate ON support_ticket_feedback_history;
DROP TRIGGER IF EXISTS support_ticket_feedback_history_immutable ON support_ticket_feedback_history;
DROP FUNCTION IF EXISTS cbms_support_feedback_history_guard();
SQL);
        Schema::dropIfExists('support_ticket_feedback_history');
        Schema::dropIfExists('support_ticket_feedback');
    }
};
