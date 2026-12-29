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
        Schema::create('commercial_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('family', 40);
            $table->string('subject_reference', 150);
            $table->string('commercial_account_reference', 150);
            $table->string('product_reference', 100);
            $table->unsignedBigInteger('product_version');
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
            $table->index(['family', 'subject_reference', 'state'], 'commercial_subscription_subject_state');
        });
        Schema::create('commercial_subscription_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('subscription_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('subscription_id')->references('id')->on('commercial_subscriptions')->restrictOnDelete();
            $table->unique(['subscription_id', 'revision'], 'commercial_subscription_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_subscriptions ADD CONSTRAINT commercial_subscription_shape CHECK (
    family IN ('service_provider','customer') AND
    state IN ('pending_activation','trial','active','grace_period','suspended','cancelled','expired') AND
    product_version > 0 AND revision > 0 AND
    jsonb_typeof(accepted_terms) = 'object' AND
    accepted_terms_fingerprint ~ '^[0-9a-f]{64}$' AND
    length(btrim(subject_reference)) > 0 AND length(btrim(commercial_account_reference)) > 0 AND
    length(btrim(product_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0 AND
    (effective_until IS NULL OR effective_until > effective_from)
);
ALTER TABLE commercial_subscription_history ADD CONSTRAINT commercial_subscription_history_shape CHECK (
    revision > 0 AND to_state IN ('pending_activation','trial','active','grace_period','suspended','cancelled','expired') AND
    (from_state IS NULL OR from_state IN ('pending_activation','trial','active','grace_period','suspended','cancelled','expired')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE UNIQUE INDEX commercial_subscription_one_open_base
    ON commercial_subscriptions (family, subject_reference)
    WHERE state IN ('pending_activation','trial','active','grace_period','suspended');
CREATE FUNCTION cbms_commercial_subscription_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial subscription history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_subscription_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_subscription_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_subscription_history_guard();
CREATE TRIGGER commercial_subscription_history_no_truncate
    BEFORE TRUNCATE ON commercial_subscription_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_subscription_history_guard();
ALTER TABLE commercial_subscriptions ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_subscription_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_subscription_history_no_truncate ON commercial_subscription_history;
DROP TRIGGER IF EXISTS commercial_subscription_history_immutable ON commercial_subscription_history;
DROP FUNCTION IF EXISTS cbms_commercial_subscription_history_guard();
DROP INDEX IF EXISTS commercial_subscription_one_open_base;
SQL);
        Schema::dropIfExists('commercial_subscription_history');
        Schema::dropIfExists('commercial_subscriptions');
    }
};
