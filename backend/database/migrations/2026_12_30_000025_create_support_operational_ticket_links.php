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
        Schema::create('support_operational_ticket_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('ticket_revision');
            $table->string('operational_record_type', 30);
            $table->uuid('operational_record_id');
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->unique(['ticket_id', 'operational_record_type', 'operational_record_id']);
            $table->index(['operational_record_type', 'operational_record_id']);
        });
        Schema::create('support_operational_ticket_link_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('link_id');
            $table->unsignedBigInteger('revision');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('link_id')->references('id')->on('support_operational_ticket_links')->restrictOnDelete();
            $table->unique(['link_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_operational_ticket_links ADD CONSTRAINT support_operational_ticket_link_shape CHECK (
    ticket_revision > 0 AND operational_record_type IN ('major_incident','support_problem') AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_operational_ticket_link_history ADD CONSTRAINT support_operational_ticket_link_history_shape CHECK (
    revision > 0 AND jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_operational_ticket_link_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support operational ticket-link history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_operational_ticket_link_history_immutable
    BEFORE UPDATE OR DELETE ON support_operational_ticket_link_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_operational_ticket_link_history_guard();
CREATE TRIGGER support_operational_ticket_link_history_no_truncate
    BEFORE TRUNCATE ON support_operational_ticket_link_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_operational_ticket_link_history_guard();
ALTER TABLE support_operational_ticket_links ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_operational_ticket_link_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_operational_ticket_link_history_no_truncate ON support_operational_ticket_link_history;
DROP TRIGGER IF EXISTS support_operational_ticket_link_history_immutable ON support_operational_ticket_link_history;
DROP FUNCTION IF EXISTS cbms_support_operational_ticket_link_history_guard();
SQL);
        Schema::dropIfExists('support_operational_ticket_link_history');
        Schema::dropIfExists('support_operational_ticket_links');
    }
};
