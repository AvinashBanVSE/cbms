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
        Schema::create('commercial_ledger_period_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('period_id');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('action', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('period_id')->references('id')->on('commercial_ledger_periods')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_ledger_period_history ADD CONSTRAINT commercial_ledger_period_history_shape CHECK (
    to_state IN ('open','closed') AND
    (from_state IS NULL OR from_state IN ('open','closed')) AND
    action IN ('opened','closed','reopened') AND
    jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_ledger_period_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Commercial ledger period history is immutable';
END $$;
CREATE TRIGGER commercial_ledger_period_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_ledger_period_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_ledger_period_history_guard();
CREATE TRIGGER commercial_ledger_period_history_no_truncate
    BEFORE TRUNCATE ON commercial_ledger_period_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_ledger_period_history_guard();
ALTER TABLE commercial_ledger_period_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_ledger_period_history_no_truncate ON commercial_ledger_period_history;
DROP TRIGGER IF EXISTS commercial_ledger_period_history_immutable ON commercial_ledger_period_history;
DROP FUNCTION IF EXISTS cbms_commercial_ledger_period_history_guard();
SQL);
        Schema::dropIfExists('commercial_ledger_period_history');
    }
};
