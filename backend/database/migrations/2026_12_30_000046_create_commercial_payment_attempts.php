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
        Schema::create('commercial_payment_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->uuid('invoice_id');
            $table->string('method_reference', 150);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('idempotency_key', 150);
            $table->string('state', 30)->default('initiated');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('outcome_provider_reference', 150)->nullable();
            $table->string('outcome_evidence_reference', 150)->nullable();
            $table->jsonb('snapshot');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('invoice_id')->references('id')->on('commercial_invoices')->restrictOnDelete();
            $table->unique(['context_reference', 'idempotency_key'], 'commercial_payment_idempotency_identity');
        });
        Schema::create('commercial_payment_attempt_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attempt_id');
            $table->unsignedBigInteger('revision');
            $table->string('state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('attempt_id')->references('id')->on('commercial_payment_attempts')->restrictOnDelete();
            $table->unique(['attempt_id', 'revision'], 'commercial_payment_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_payment_attempts ADD CONSTRAINT commercial_payment_attempt_shape CHECK (
    amount_minor > 0 AND currency = 'INR' AND revision > 0 AND
    state IN ('initiated','processing','successful','failed','reversed_refunded') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(context_reference)) > 0 AND
    length(btrim(method_reference)) > 0 AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    ((state IN ('successful','failed','reversed_refunded') AND outcome_provider_reference IS NOT NULL
        AND outcome_evidence_reference IS NOT NULL)
      OR (state IN ('initiated','processing') AND outcome_provider_reference IS NULL
        AND outcome_evidence_reference IS NULL))
);
ALTER TABLE commercial_payment_attempt_history ADD CONSTRAINT commercial_payment_history_shape CHECK (
    revision > 0 AND state IN ('initiated','processing','successful','failed','reversed_refunded') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_payment_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial payment history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_payment_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_payment_attempt_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_payment_history_guard();
CREATE TRIGGER commercial_payment_history_no_truncate
    BEFORE TRUNCATE ON commercial_payment_attempt_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_payment_history_guard();
ALTER TABLE commercial_payment_attempts ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_payment_attempt_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_payment_history_no_truncate ON commercial_payment_attempt_history;
DROP TRIGGER IF EXISTS commercial_payment_history_immutable ON commercial_payment_attempt_history;
DROP FUNCTION IF EXISTS cbms_commercial_payment_history_guard();
SQL);
        Schema::dropIfExists('commercial_payment_attempt_history');
        Schema::dropIfExists('commercial_payment_attempts');
    }
};
