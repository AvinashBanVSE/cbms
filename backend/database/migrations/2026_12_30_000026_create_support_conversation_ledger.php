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
        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('ticket_revision');
            $table->unsignedBigInteger('sequence');
            $table->string('message_reference', 80)->unique();
            $table->string('projection', 35);
            $table->string('visibility_context_reference', 150);
            $table->string('recipient_reference', 150)->nullable();
            $table->string('author_reference', 150);
            $table->text('body');
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->unique(['ticket_id', 'sequence']);
            $table->index(['ticket_id', 'projection', 'recorded_at']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_ticket_messages ADD CONSTRAINT support_ticket_message_shape CHECK (
    ticket_revision > 0 AND sequence > 0 AND length(btrim(message_reference)) > 0 AND
    projection IN ('customer_reply','provider_internal_note','main_portal_internal_note','escalation_message','system_event') AND
    length(btrim(visibility_context_reference)) > 0 AND length(btrim(author_reference)) > 0 AND
    length(btrim(body)) > 0 AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    (projection <> 'escalation_message' OR recipient_reference IS NOT NULL)
);
CREATE FUNCTION cbms_support_ticket_message_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support ticket messages are append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_message_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_messages
    FOR EACH ROW EXECUTE FUNCTION cbms_support_ticket_message_guard();
CREATE TRIGGER support_ticket_message_no_truncate
    BEFORE TRUNCATE ON support_ticket_messages
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_ticket_message_guard();
ALTER TABLE support_ticket_messages ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_message_no_truncate ON support_ticket_messages;
DROP TRIGGER IF EXISTS support_ticket_message_immutable ON support_ticket_messages;
DROP FUNCTION IF EXISTS cbms_support_ticket_message_guard();
SQL);
        Schema::dropIfExists('support_ticket_messages');
    }
};
