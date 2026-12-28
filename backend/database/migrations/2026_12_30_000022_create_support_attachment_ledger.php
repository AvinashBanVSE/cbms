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
        Schema::create('support_ticket_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->string('attachment_reference', 80)->unique();
            $table->string('filename', 255);
            $table->string('declared_content_type', 150);
            $table->unsignedBigInteger('byte_size');
            $table->string('storage_reference', 255)->nullable();
            $table->string('content_digest', 128)->nullable();
            $table->string('state', 30)->default('pending_validation');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'state']);
        });
        Schema::create('support_ticket_attachment_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attachment_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('attachment_id')->references('id')->on('support_ticket_attachments')->restrictOnDelete();
            $table->unique(['attachment_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_ticket_attachments ADD CONSTRAINT support_attachment_shape CHECK (
    length(btrim(attachment_reference)) > 0 AND length(btrim(filename)) > 0 AND
    length(btrim(declared_content_type)) > 0 AND byte_size > 0 AND byte_size <= 10485760 AND
    state IN ('pending_validation','available','quarantined','rejected','removed') AND revision > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    (state <> 'available' OR (storage_reference IS NOT NULL AND content_digest IS NOT NULL))
);
ALTER TABLE support_ticket_attachment_history ADD CONSTRAINT support_attachment_history_shape CHECK (
    revision > 0 AND to_state IN ('pending_validation','available','quarantined','rejected','removed') AND
    (from_state IS NULL OR from_state IN ('pending_validation','available','quarantined','rejected','removed')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_attachment_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support attachment history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_attachment_history_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_attachment_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_attachment_history_guard();
CREATE TRIGGER support_attachment_history_no_truncate
    BEFORE TRUNCATE ON support_ticket_attachment_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_attachment_history_guard();
ALTER TABLE support_ticket_attachments ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_ticket_attachment_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_attachment_history_no_truncate ON support_ticket_attachment_history;
DROP TRIGGER IF EXISTS support_attachment_history_immutable ON support_ticket_attachment_history;
DROP FUNCTION IF EXISTS cbms_support_attachment_history_guard();
SQL);
        Schema::dropIfExists('support_ticket_attachment_history');
        Schema::dropIfExists('support_ticket_attachments');
    }
};
