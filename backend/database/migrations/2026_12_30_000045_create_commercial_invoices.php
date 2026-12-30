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
        Schema::create('commercial_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('commercial_account_reference', 150);
            $table->string('currency', 3);
            $table->timestampTz('due_at', 6);
            $table->unsignedBigInteger('total_minor');
            $table->string('state', 30)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->jsonb('snapshot');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['commercial_account_reference', 'state'], 'commercial_invoice_account_state');
        });
        Schema::create('commercial_invoice_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id');
            $table->string('line_reference', 150);
            $table->string('source_reference', 150);
            $table->string('product_reference', 100);
            $table->unsignedBigInteger('product_version');
            $table->string('price_reference', 100);
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('amount_minor');
            $table->jsonb('snapshot');
            $table->timestampTz('created_at', 6);
            $table->foreign('invoice_id')->references('id')->on('commercial_invoices')->restrictOnDelete();
            $table->unique(['invoice_id', 'line_reference'], 'commercial_invoice_line_identity');
        });
        Schema::create('commercial_invoice_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id');
            $table->unsignedBigInteger('revision');
            $table->string('state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('invoice_id')->references('id')->on('commercial_invoices')->restrictOnDelete();
            $table->unique(['invoice_id', 'revision'], 'commercial_invoice_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_invoices ADD CONSTRAINT commercial_invoice_shape CHECK (
    currency = 'INR' AND total_minor > 0 AND revision > 0 AND
    state IN ('draft','open','partially_paid','paid','past_due','void','uncollectible') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(context_reference)) > 0 AND
    length(btrim(commercial_account_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE commercial_invoice_lines ADD CONSTRAINT commercial_invoice_line_shape CHECK (
    product_version > 0 AND quantity > 0 AND amount_minor > 0 AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(line_reference)) > 0 AND
    length(btrim(source_reference)) > 0 AND length(btrim(product_reference)) > 0 AND
    length(btrim(price_reference)) > 0
);
ALTER TABLE commercial_invoice_history ADD CONSTRAINT commercial_invoice_history_shape CHECK (
    revision > 0 AND state IN ('draft','open','partially_paid','paid','past_due','void','uncollectible') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_invoice_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial invoice history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_invoice_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_invoice_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_invoice_history_guard();
CREATE TRIGGER commercial_invoice_history_no_truncate
    BEFORE TRUNCATE ON commercial_invoice_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_invoice_history_guard();
CREATE FUNCTION cbms_commercial_invoice_lines_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Commercial invoice lines are immutable';
END $$;
CREATE TRIGGER commercial_invoice_lines_immutable
    BEFORE UPDATE OR DELETE ON commercial_invoice_lines
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_invoice_lines_guard();
ALTER TABLE commercial_invoices ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_invoice_lines ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_invoice_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_invoice_lines_immutable ON commercial_invoice_lines;
DROP FUNCTION IF EXISTS cbms_commercial_invoice_lines_guard();
DROP TRIGGER IF EXISTS commercial_invoice_history_no_truncate ON commercial_invoice_history;
DROP TRIGGER IF EXISTS commercial_invoice_history_immutable ON commercial_invoice_history;
DROP FUNCTION IF EXISTS cbms_commercial_invoice_history_guard();
SQL);
        Schema::dropIfExists('commercial_invoice_history');
        Schema::dropIfExists('commercial_invoice_lines');
        Schema::dropIfExists('commercial_invoices');
    }
};
