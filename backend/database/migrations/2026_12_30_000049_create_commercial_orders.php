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
        Schema::create('commercial_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('commercial_account_reference', 150);
            $table->string('subject_reference', 150);
            $table->string('operation_reference', 150);
            $table->jsonb('accepted_terms');
            $table->char('accepted_terms_fingerprint', 64);
            $table->timestampTz('effective_at', 6)->nullable();
            $table->timestampTz('expires_at', 6)->nullable();
            $table->string('idempotency_key', 150);
            $table->string('state', 30)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('terminal_evidence_reference', 150)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('commercial_account_reference')->references('stable_reference')->on('commercial_accounts')
                ->restrictOnDelete();
            $table->unique(['context_reference', 'idempotency_key'], 'commercial_order_idempotency_identity');
        });
        Schema::create('commercial_order_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id');
            $table->unsignedBigInteger('revision');
            $table->string('state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('order_id')->references('id')->on('commercial_orders')->restrictOnDelete();
            $table->unique(['order_id', 'revision'], 'commercial_order_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_orders ADD CONSTRAINT commercial_order_shape CHECK (
    revision > 0 AND state IN ('draft','pending','completed','cancelled','expired','failed') AND
    jsonb_typeof(accepted_terms) = 'object' AND accepted_terms_fingerprint ~ '^[a-f0-9]{64}$' AND
    length(btrim(context_reference)) > 0 AND length(btrim(commercial_account_reference)) > 0 AND
    length(btrim(subject_reference)) > 0 AND length(btrim(operation_reference)) > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_order_history ADD CONSTRAINT commercial_order_history_shape CHECK (
    revision > 0 AND state IN ('draft','pending','completed','cancelled','expired','failed') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_order_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial order history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_order_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_order_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_order_history_guard();
CREATE TRIGGER commercial_order_history_no_truncate
    BEFORE TRUNCATE ON commercial_order_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_order_history_guard();
ALTER TABLE commercial_orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_order_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_order_history_no_truncate ON commercial_order_history;
DROP TRIGGER IF EXISTS commercial_order_history_immutable ON commercial_order_history;
DROP FUNCTION IF EXISTS cbms_commercial_order_history_guard();
SQL);
        Schema::dropIfExists('commercial_order_history');
        Schema::dropIfExists('commercial_orders');
    }
};
