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
        Schema::create('commercial_settlement_obligations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('obligation_reference', 150);
            $table->string('beneficiary_reference', 150);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['context_reference', 'obligation_reference'], 'commercial_settlement_obligation_identity');
        });
        Schema::create('commercial_payouts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('beneficiary_reference', 150);
            $table->string('method_reference', 150);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('idempotency_key', 150);
            $table->string('state', 30)->default('pending');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('outcome_provider_reference', 150)->nullable();
            $table->string('outcome_evidence_reference', 150)->nullable();
            $table->jsonb('snapshot');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['context_reference', 'idempotency_key'], 'commercial_payout_idempotency_identity');
        });
        Schema::create('commercial_payout_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('payout_id');
            $table->uuid('obligation_id');
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->timestampTz('created_at', 6);
            $table->foreign('payout_id')->references('id')->on('commercial_payouts')->restrictOnDelete();
            $table->foreign('obligation_id')->references('id')->on('commercial_settlement_obligations')->restrictOnDelete();
            $table->unique(['payout_id', 'obligation_id'], 'commercial_payout_allocation_identity');
        });
        Schema::create('commercial_payout_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('payout_id');
            $table->unsignedBigInteger('revision');
            $table->string('state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('payout_id')->references('id')->on('commercial_payouts')->restrictOnDelete();
            $table->unique(['payout_id', 'revision'], 'commercial_payout_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_settlement_obligations ADD CONSTRAINT commercial_settlement_obligation_shape CHECK (
    amount_minor > 0 AND currency = 'INR' AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(context_reference)) > 0 AND length(btrim(obligation_reference)) > 0 AND
    length(btrim(beneficiary_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_payouts ADD CONSTRAINT commercial_payout_shape CHECK (
    amount_minor > 0 AND currency = 'INR' AND revision > 0 AND
    state IN ('pending','processing','successful','failed','cancelled') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(context_reference)) > 0 AND
    length(btrim(beneficiary_reference)) > 0 AND length(btrim(method_reference)) > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    ((state IN ('successful','failed') AND outcome_provider_reference IS NOT NULL
        AND outcome_evidence_reference IS NOT NULL)
      OR (state IN ('pending','processing','cancelled') AND outcome_provider_reference IS NULL
        AND outcome_evidence_reference IS NULL))
);
ALTER TABLE commercial_payout_allocations ADD CONSTRAINT commercial_payout_allocation_shape CHECK (
    amount_minor > 0 AND currency = 'INR'
);
ALTER TABLE commercial_payout_history ADD CONSTRAINT commercial_payout_history_shape CHECK (
    revision > 0 AND state IN ('pending','processing','successful','failed','cancelled') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_payout_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial payout history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_payout_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_payout_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_payout_history_guard();
CREATE TRIGGER commercial_payout_history_no_truncate
    BEFORE TRUNCATE ON commercial_payout_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_payout_history_guard();
ALTER TABLE commercial_settlement_obligations ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_payouts ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_payout_allocations ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_payout_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_payout_history_no_truncate ON commercial_payout_history;
DROP TRIGGER IF EXISTS commercial_payout_history_immutable ON commercial_payout_history;
DROP FUNCTION IF EXISTS cbms_commercial_payout_history_guard();
SQL);
        Schema::dropIfExists('commercial_payout_history');
        Schema::dropIfExists('commercial_payout_allocations');
        Schema::dropIfExists('commercial_payouts');
        Schema::dropIfExists('commercial_settlement_obligations');
    }
};
