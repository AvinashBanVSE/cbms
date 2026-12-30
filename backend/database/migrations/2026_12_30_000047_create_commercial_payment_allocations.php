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
        Schema::create('commercial_payment_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('payment_attempt_id');
            $table->uuid('invoice_id');
            $table->unsignedBigInteger('amount_minor');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('payment_attempt_id')->references('id')->on('commercial_payment_attempts')->restrictOnDelete();
            $table->foreign('invoice_id')->references('id')->on('commercial_invoices')->restrictOnDelete();
            $table->unique('payment_attempt_id', 'commercial_payment_allocation_attempt_identity');
        });
        Schema::create('commercial_invoice_allocations_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id');
            $table->uuid('allocation_id');
            $table->string('state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('invoice_id')->references('id')->on('commercial_invoices')->restrictOnDelete();
            $table->foreign('allocation_id')->references('id')->on('commercial_payment_allocations')->restrictOnDelete();
            $table->unique('allocation_id', 'commercial_invoice_allocation_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_payment_allocations ADD CONSTRAINT commercial_payment_allocation_shape CHECK (
    amount_minor > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_invoice_allocations_history ADD CONSTRAINT commercial_invoice_allocation_history_shape CHECK (
    state IN ('partially_paid','paid') AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_invoice_allocation_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial invoice allocation history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_invoice_allocation_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_invoice_allocations_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_invoice_allocation_history_guard();
CREATE TRIGGER commercial_invoice_allocation_history_no_truncate
    BEFORE TRUNCATE ON commercial_invoice_allocations_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_invoice_allocation_history_guard();
ALTER TABLE commercial_payment_allocations ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_invoice_allocations_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_invoice_allocation_history_no_truncate ON commercial_invoice_allocations_history;
DROP TRIGGER IF EXISTS commercial_invoice_allocation_history_immutable ON commercial_invoice_allocations_history;
DROP FUNCTION IF EXISTS cbms_commercial_invoice_allocation_history_guard();
SQL);
        Schema::dropIfExists('commercial_invoice_allocations_history');
        Schema::dropIfExists('commercial_payment_allocations');
    }
};
