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
        Schema::create('commercial_ledger_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('stable_reference', 150)->unique('commercial_ledger_account_reference_identity');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['context_reference', 'stable_reference'], 'commercial_ledger_account_context_identity');
        });
        Schema::create('commercial_ledger_periods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('stable_reference', 150);
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6);
            $table->string('state', 20)->default('open');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['context_reference', 'stable_reference'], 'commercial_ledger_period_identity');
        });
        Schema::create('commercial_ledger_journals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_reference', 150);
            $table->string('period_reference', 150);
            $table->string('source_event_reference', 150);
            $table->string('idempotency_key', 150);
            $table->string('state', 20)->default('posted');
            $table->jsonb('snapshot');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['context_reference', 'source_event_reference'], 'commercial_ledger_source_event_identity');
            $table->unique(['context_reference', 'idempotency_key'], 'commercial_ledger_idempotency_identity');
        });
        Schema::create('commercial_ledger_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('journal_id');
            $table->string('line_reference', 150);
            $table->string('account_reference', 150);
            $table->string('side', 10);
            $table->unsignedBigInteger('amount_minor');
            $table->timestampTz('created_at', 6);
            $table->foreign('journal_id')->references('id')->on('commercial_ledger_journals')->restrictOnDelete();
            $table->unique(['journal_id', 'line_reference'], 'commercial_ledger_line_identity');
        });
        Schema::create('commercial_ledger_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('journal_id');
            $table->string('action', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('journal_id')->references('id')->on('commercial_ledger_journals')->restrictOnDelete();
            $table->unique(['journal_id', 'action'], 'commercial_ledger_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_ledger_periods ADD CONSTRAINT commercial_ledger_period_shape CHECK (
    state IN ('open','closed') AND ends_at > starts_at AND
    length(btrim(context_reference)) > 0 AND length(btrim(stable_reference)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_ledger_journals ADD CONSTRAINT commercial_ledger_journal_shape CHECK (
    state = 'posted' AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(context_reference)) > 0 AND length(btrim(period_reference)) > 0 AND
    length(btrim(source_event_reference)) > 0 AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_ledger_entries ADD CONSTRAINT commercial_ledger_entry_shape CHECK (
    side IN ('debit','credit') AND amount_minor > 0 AND
    length(btrim(line_reference)) > 0 AND length(btrim(account_reference)) > 0
);
ALTER TABLE commercial_ledger_history ADD CONSTRAINT commercial_ledger_history_shape CHECK (
    action = 'posted' AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_ledger_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Posted commercial ledger records are immutable';
END $$;
CREATE TRIGGER commercial_ledger_journal_immutable
    BEFORE UPDATE OR DELETE ON commercial_ledger_journals
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_ledger_immutable();
CREATE TRIGGER commercial_ledger_entry_immutable
    BEFORE UPDATE OR DELETE ON commercial_ledger_entries
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_ledger_immutable();
CREATE TRIGGER commercial_ledger_history_immutable
    BEFORE UPDATE OR DELETE OR TRUNCATE ON commercial_ledger_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_ledger_immutable();
ALTER TABLE commercial_ledger_accounts ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_ledger_periods ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_ledger_journals ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_ledger_entries ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_ledger_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_ledger_history_immutable ON commercial_ledger_history;
DROP TRIGGER IF EXISTS commercial_ledger_entry_immutable ON commercial_ledger_entries;
DROP TRIGGER IF EXISTS commercial_ledger_journal_immutable ON commercial_ledger_journals;
DROP FUNCTION IF EXISTS cbms_commercial_ledger_immutable();
SQL);
        Schema::dropIfExists('commercial_ledger_history');
        Schema::dropIfExists('commercial_ledger_entries');
        Schema::dropIfExists('commercial_ledger_journals');
        Schema::dropIfExists('commercial_ledger_periods');
        Schema::dropIfExists('commercial_ledger_accounts');
    }
};
