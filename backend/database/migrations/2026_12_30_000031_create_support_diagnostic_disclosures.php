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
        Schema::create('support_diagnostic_disclosures', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->string('requester_reference', 150);
            $table->string('recipient_reference', 150);
            $table->string('purpose', 100);
            $table->string('field_scope', 200);
            $table->string('projection_reference', 150);
            $table->string('underlying_authority_reference', 150);
            $table->string('approval_reference', 150);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'recipient_reference', 'expires_at']);
        });
        Schema::create('support_diagnostic_disclosure_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('disclosure_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('disclosure_id')->references('id')->on('support_diagnostic_disclosures')->restrictOnDelete();
            $table->unique(['disclosure_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_diagnostic_disclosures ADD CONSTRAINT support_diagnostic_disclosure_shape CHECK (
    length(btrim(requester_reference)) > 0 AND length(btrim(recipient_reference)) > 0 AND
    length(btrim(purpose)) > 0 AND length(btrim(field_scope)) > 0 AND
    length(btrim(projection_reference)) > 0 AND length(btrim(underlying_authority_reference)) > 0 AND
    length(btrim(approval_reference)) > 0 AND expires_at > created_at AND
    (revoked_at IS NULL OR revoked_at >= created_at) AND revision > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE support_diagnostic_disclosure_history ADD CONSTRAINT support_diagnostic_disclosure_history_shape CHECK (
    revision > 0 AND action IN ('granted','revoked') AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_diagnostic_disclosure_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support diagnostic disclosure history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_diagnostic_disclosure_history_immutable
    BEFORE UPDATE OR DELETE ON support_diagnostic_disclosure_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_diagnostic_disclosure_history_guard();
CREATE TRIGGER support_diagnostic_disclosure_history_no_truncate
    BEFORE TRUNCATE ON support_diagnostic_disclosure_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_diagnostic_disclosure_history_guard();
ALTER TABLE support_diagnostic_disclosures ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_diagnostic_disclosure_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_diagnostic_disclosure_history_no_truncate ON support_diagnostic_disclosure_history;
DROP TRIGGER IF EXISTS support_diagnostic_disclosure_history_immutable ON support_diagnostic_disclosure_history;
DROP FUNCTION IF EXISTS cbms_support_diagnostic_disclosure_history_guard();
SQL);
        Schema::dropIfExists('support_diagnostic_disclosure_history');
        Schema::dropIfExists('support_diagnostic_disclosures');
    }
};
