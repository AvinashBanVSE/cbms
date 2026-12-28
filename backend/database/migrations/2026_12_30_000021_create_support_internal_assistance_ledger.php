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
        Schema::create('support_internal_assistance_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('request_reference', 80)->unique();
            $table->uuid('source_ticket_id');
            $table->string('submitting_desk_reference', 150);
            $table->string('receiving_desk_reference', 150);
            $table->string('purpose', 100);
            $table->string('state', 30)->default('submitted');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('source_ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['source_ticket_id', 'state']);
        });
        Schema::create('support_internal_assistance_request_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('request_id')->references('id')
                ->on('support_internal_assistance_requests')->restrictOnDelete();
            $table->unique(['request_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_internal_assistance_requests ADD CONSTRAINT support_iar_shape CHECK (
    length(btrim(request_reference)) > 0 AND state IN ('submitted','accepted','in_progress','awaiting_information','resolved','completed','rejected','cancelled') AND
    revision > 0 AND length(btrim(submitting_desk_reference)) > 0 AND length(btrim(receiving_desk_reference)) > 0 AND
    length(btrim(purpose)) > 0 AND length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE support_internal_assistance_request_history ADD CONSTRAINT support_iar_history_shape CHECK (
    revision > 0 AND to_state IN ('submitted','accepted','in_progress','awaiting_information','resolved','completed','rejected','cancelled') AND
    (from_state IS NULL OR from_state IN ('submitted','accepted','in_progress','awaiting_information','resolved','completed','rejected','cancelled')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_iar_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Internal Assistance Request history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_iar_history_immutable
    BEFORE UPDATE OR DELETE ON support_internal_assistance_request_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_iar_history_guard();
CREATE TRIGGER support_iar_history_no_truncate
    BEFORE TRUNCATE ON support_internal_assistance_request_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_iar_history_guard();
ALTER TABLE support_internal_assistance_requests ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_internal_assistance_request_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_iar_history_no_truncate ON support_internal_assistance_request_history;
DROP TRIGGER IF EXISTS support_iar_history_immutable ON support_internal_assistance_request_history;
DROP FUNCTION IF EXISTS cbms_support_iar_history_guard();
SQL);
        Schema::dropIfExists('support_internal_assistance_request_history');
        Schema::dropIfExists('support_internal_assistance_requests');
    }
};
