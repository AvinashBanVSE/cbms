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
        Schema::create('support_attachment_validation_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attachment_id');
            $table->unsignedBigInteger('attachment_revision');
            $table->string('actual_filename', 255);
            $table->string('actual_content_type', 150);
            $table->unsignedBigInteger('actual_byte_size');
            $table->string('content_digest', 128);
            $table->string('scan_outcome', 20);
            $table->string('scanner_reference', 150);
            $table->string('scanner_version', 80);
            $table->timestampTz('checked_at', 6);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->foreign('attachment_id')->references('id')->on('support_ticket_attachments')->restrictOnDelete();
            $table->index(['attachment_id', 'attachment_revision', 'scan_outcome']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_attachment_validation_evidence ADD CONSTRAINT support_attachment_validation_evidence_shape CHECK (
    attachment_revision > 0 AND length(btrim(actual_filename)) > 0 AND
    length(btrim(actual_content_type)) > 0 AND actual_byte_size > 0 AND actual_byte_size <= 10485760 AND
    length(btrim(content_digest)) > 0 AND scan_outcome IN ('clear','malicious','unavailable') AND
    length(btrim(scanner_reference)) > 0 AND length(btrim(scanner_version)) > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_attachment_validation_evidence_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support attachment validation evidence is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_attachment_validation_evidence_immutable
    BEFORE UPDATE OR DELETE ON support_attachment_validation_evidence
    FOR EACH ROW EXECUTE FUNCTION cbms_support_attachment_validation_evidence_guard();
CREATE TRIGGER support_attachment_validation_evidence_no_truncate
    BEFORE TRUNCATE ON support_attachment_validation_evidence
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_attachment_validation_evidence_guard();
ALTER TABLE support_attachment_validation_evidence ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_attachment_validation_evidence_no_truncate ON support_attachment_validation_evidence;
DROP TRIGGER IF EXISTS support_attachment_validation_evidence_immutable ON support_attachment_validation_evidence;
DROP FUNCTION IF EXISTS cbms_support_attachment_validation_evidence_guard();
SQL);
        Schema::dropIfExists('support_attachment_validation_evidence');
    }
};
