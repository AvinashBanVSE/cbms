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
        Schema::create('commercial_purchased_addons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('base_subscription_id')->nullable();
            $table->string('independent_service_reference', 150)->nullable();
            $table->string('addon_type', 30);
            $table->string('subject_reference', 150);
            $table->string('commercial_account_reference', 150);
            $table->string('addon_reference', 100);
            $table->unsignedBigInteger('addon_version');
            $table->jsonb('accepted_terms');
            $table->char('accepted_terms_fingerprint', 64);
            $table->timestampTz('effective_from', 6);
            $table->timestampTz('effective_until', 6)->nullable();
            $table->string('state', 30)->default('pending_activation');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('base_subscription_id')->references('id')->on('commercial_subscriptions')->restrictOnDelete();
            $table->index(['subject_reference', 'commercial_account_reference', 'state'], 'commercial_addon_subject_state');
            $table->index(['addon_reference', 'addon_version'], 'commercial_addon_catalogue_reference');
        });
        Schema::create('commercial_purchased_addon_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('addon_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('addon_id')->references('id')->on('commercial_purchased_addons')->restrictOnDelete();
            $table->unique(['addon_id', 'revision'], 'commercial_purchased_addon_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_purchased_addons ADD CONSTRAINT commercial_purchased_addon_shape CHECK (
    addon_type IN ('capacity','feature','usage','service') AND
    state IN ('pending_activation','active','suspended','cancelled','expired') AND
    addon_version > 0 AND revision > 0 AND
    jsonb_typeof(accepted_terms) = 'object' AND
    accepted_terms_fingerprint ~ '^[0-9a-f]{64}$' AND
    ((base_subscription_id IS NOT NULL AND independent_service_reference IS NULL)
        OR (base_subscription_id IS NULL AND independent_service_reference IS NOT NULL)) AND
    length(btrim(subject_reference)) > 0 AND length(btrim(commercial_account_reference)) > 0 AND
    length(btrim(addon_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0 AND
    (effective_until IS NULL OR effective_until > effective_from)
);
ALTER TABLE commercial_purchased_addon_history ADD CONSTRAINT commercial_purchased_addon_history_shape CHECK (
    revision > 0 AND to_state IN ('pending_activation','active','suspended','cancelled','expired') AND
    (from_state IS NULL OR from_state IN ('pending_activation','active','suspended','cancelled','expired')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE OR REPLACE FUNCTION cbms_commercial_purchased_addon_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Purchased add-on history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_purchased_addon_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_purchased_addon_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_purchased_addon_history_guard();
CREATE TRIGGER commercial_purchased_addon_history_no_truncate
    BEFORE TRUNCATE ON commercial_purchased_addon_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_purchased_addon_history_guard();
ALTER TABLE commercial_purchased_addons ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_purchased_addon_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_purchased_addon_history_no_truncate ON commercial_purchased_addon_history;
DROP TRIGGER IF EXISTS commercial_purchased_addon_history_immutable ON commercial_purchased_addon_history;
DROP FUNCTION IF EXISTS cbms_commercial_purchased_addon_history_guard();
SQL);
        Schema::dropIfExists('commercial_purchased_addon_history');
        Schema::dropIfExists('commercial_purchased_addons');
    }
};
