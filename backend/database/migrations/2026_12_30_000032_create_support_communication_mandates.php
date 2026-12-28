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
        Schema::create('support_communication_mandates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->string('provider_reference', 150);
            $table->string('context_reference', 150);
            $table->string('operation_reference', 150);
            $table->string('purpose', 100);
            $table->string('authorized_actor_reference', 150);
            $table->string('sender_identity_reference', 150);
            $table->string('content_template_reference', 150);
            $table->string('authorization_reference', 150);
            $table->timestampTz('valid_from', 6);
            $table->timestampTz('valid_until', 6);
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'provider_reference', 'valid_until']);
        });
        Schema::create('support_communication_mandate_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('mandate_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('mandate_id')->references('id')->on('support_communication_mandates')->restrictOnDelete();
            $table->unique(['mandate_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_communication_mandates ADD CONSTRAINT support_communication_mandate_shape CHECK (
    length(btrim(provider_reference)) > 0 AND length(btrim(context_reference)) > 0 AND
    length(btrim(operation_reference)) > 0 AND length(btrim(purpose)) > 0 AND
    length(btrim(authorized_actor_reference)) > 0 AND length(btrim(sender_identity_reference)) > 0 AND
    length(btrim(content_template_reference)) > 0 AND length(btrim(authorization_reference)) > 0 AND
    valid_until > valid_from AND (revoked_at IS NULL OR revoked_at >= valid_from) AND revision > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE support_communication_mandate_history ADD CONSTRAINT support_communication_mandate_history_shape CHECK (
    revision > 0 AND action IN ('granted','revoked') AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_communication_mandate_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support communication mandate history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_communication_mandate_history_immutable
    BEFORE UPDATE OR DELETE ON support_communication_mandate_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_communication_mandate_history_guard();
CREATE TRIGGER support_communication_mandate_history_no_truncate
    BEFORE TRUNCATE ON support_communication_mandate_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_communication_mandate_history_guard();
ALTER TABLE support_communication_mandates ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_communication_mandate_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_communication_mandate_history_no_truncate ON support_communication_mandate_history;
DROP TRIGGER IF EXISTS support_communication_mandate_history_immutable ON support_communication_mandate_history;
DROP FUNCTION IF EXISTS cbms_support_communication_mandate_history_guard();
SQL);
        Schema::dropIfExists('support_communication_mandate_history');
        Schema::dropIfExists('support_communication_mandates');
    }
};
