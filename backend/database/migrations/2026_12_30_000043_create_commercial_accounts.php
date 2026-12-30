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
        Schema::create('commercial_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('stable_reference', 150)->unique('commercial_account_reference_identity');
            $table->string('provider_context_reference', 150);
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
        });
        Schema::create('commercial_account_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('account_id');
            $table->unsignedBigInteger('revision');
            $table->string('action', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('account_id')->references('id')->on('commercial_accounts')->restrictOnDelete();
            $table->unique(['account_id', 'revision', 'action'], 'commercial_account_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_accounts ADD CONSTRAINT commercial_account_shape CHECK (
    revision > 0 AND
    length(btrim(stable_reference)) > 0 AND
    length(btrim(provider_context_reference)) > 0 AND
    length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
ALTER TABLE commercial_account_history ADD CONSTRAINT commercial_account_history_shape CHECK (
    revision > 0 AND action = 'registered' AND
    jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_commercial_account_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial account history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_account_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_account_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_account_history_guard();
CREATE TRIGGER commercial_account_history_no_truncate
    BEFORE TRUNCATE ON commercial_account_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_account_history_guard();
ALTER TABLE commercial_accounts ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_account_history ENABLE ROW LEVEL SECURITY;

ALTER TABLE commercial_subscriptions
    ADD CONSTRAINT commercial_subscription_account_reference_fk
    FOREIGN KEY (commercial_account_reference) REFERENCES commercial_accounts(stable_reference)
    NOT VALID;
ALTER TABLE commercial_purchased_addons
    ADD CONSTRAINT commercial_purchased_addon_account_reference_fk
    FOREIGN KEY (commercial_account_reference) REFERENCES commercial_accounts(stable_reference)
    NOT VALID;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_purchased_addons DROP CONSTRAINT IF EXISTS commercial_purchased_addon_account_reference_fk;
ALTER TABLE commercial_subscriptions DROP CONSTRAINT IF EXISTS commercial_subscription_account_reference_fk;
DROP TRIGGER IF EXISTS commercial_account_history_no_truncate ON commercial_account_history;
DROP TRIGGER IF EXISTS commercial_account_history_immutable ON commercial_account_history;
DROP FUNCTION IF EXISTS cbms_commercial_account_history_guard();
SQL);
        Schema::dropIfExists('commercial_account_history');
        Schema::dropIfExists('commercial_accounts');
    }
};
