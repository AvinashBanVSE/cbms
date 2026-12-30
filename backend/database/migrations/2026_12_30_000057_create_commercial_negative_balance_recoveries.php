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
        Schema::create('commercial_negative_balance_recoveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('recovery_reference', 150);
            $table->uuid('source_journal_id');
            $table->string('account_reference', 150);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('mode', 30);
            $table->jsonb('snapshot');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('source_journal_id')->references('id')->on('commercial_ledger_journals')
                ->restrictOnDelete();
            $table->unique(['context_reference', 'recovery_reference'], 'commercial_recovery_reference_identity');
            $table->unique(['context_reference', 'source_journal_id', 'account_reference'],
                'commercial_recovery_source_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_negative_balance_recoveries ADD CONSTRAINT commercial_negative_balance_recovery_shape CHECK (
    amount_minor > 0 AND currency = 'INR' AND mode IN ('carry_forward','receivable','repayment','write_off') AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(context_reference)) > 0 AND
    length(btrim(recovery_reference)) > 0 AND length(btrim(account_reference)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_negative_balance_recovery_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial negative balance recovery is immutable'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_negative_balance_recovery_immutable
    BEFORE UPDATE OR DELETE ON commercial_negative_balance_recoveries
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_negative_balance_recovery_guard();
CREATE TRIGGER commercial_negative_balance_recovery_no_truncate
    BEFORE TRUNCATE ON commercial_negative_balance_recoveries
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_negative_balance_recovery_guard();
ALTER TABLE commercial_negative_balance_recoveries ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_negative_balance_recovery_no_truncate ON commercial_negative_balance_recoveries;
DROP TRIGGER IF EXISTS commercial_negative_balance_recovery_immutable ON commercial_negative_balance_recoveries;
DROP FUNCTION IF EXISTS cbms_commercial_negative_balance_recovery_guard();
SQL);
        Schema::dropIfExists('commercial_negative_balance_recoveries');
    }
};
