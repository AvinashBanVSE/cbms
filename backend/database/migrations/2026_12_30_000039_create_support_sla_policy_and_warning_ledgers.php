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
        Schema::create('support_sla_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('policy_reference', 150);
            $table->string('policy_version', 80);
            $table->string('cycle_type', 40);
            $table->unsignedBigInteger('target_seconds')->nullable();
            $table->jsonb('warning_thresholds');
            $table->boolean('customer_wait_pauses')->default(false);
            $table->timestampTz('effective_from', 6);
            $table->timestampTz('effective_until', 6)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->unique(['policy_reference', 'policy_version', 'cycle_type'], 'support_sla_policy_version_identity');
            $table->index(['policy_reference', 'cycle_type', 'effective_from']);
        });

        Schema::create('support_ticket_sla_warnings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('ticket_revision');
            $table->uuid('measurement_id');
            $table->string('cycle_reference', 150);
            $table->string('cycle_type', 40);
            $table->string('policy_reference', 150);
            $table->string('policy_version', 80);
            $table->string('calendar_reference', 150);
            $table->string('calendar_version', 80);
            $table->string('calendar_timezone', 80);
            $table->decimal('threshold', 5, 4);
            $table->unsignedBigInteger('target_seconds');
            $table->unsignedBigInteger('countable_elapsed_seconds');
            $table->timestampTz('reached_at', 6);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->foreign('measurement_id')->references('id')->on('support_ticket_sla_measurements')->restrictOnDelete();
            $table->unique(['ticket_id', 'cycle_reference', 'threshold'], 'support_sla_warning_cycle_threshold');
            $table->index(['ticket_id', 'cycle_type', 'reached_at']);
        });

        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_support_sla_thresholds_valid(thresholds jsonb, target_seconds bigint)
RETURNS boolean LANGUAGE plpgsql IMMUTABLE AS $$
DECLARE threshold text;
BEGIN
    IF jsonb_typeof(thresholds) <> 'array' THEN RETURN false; END IF;
    IF target_seconds IS NULL AND thresholds <> '[]'::jsonb THEN RETURN false; END IF;
    FOR threshold IN SELECT jsonb_array_elements_text(thresholds) LOOP
        IF threshold !~ '^(0|1)(\.[0-9]{1,4})?$' THEN RETURN false; END IF;
        IF threshold::numeric <= 0 OR threshold::numeric > 1 THEN RETURN false; END IF;
    END LOOP;
    RETURN true;
END $$;
ALTER TABLE support_sla_policy_versions ADD CONSTRAINT support_sla_policy_version_shape CHECK (
    length(btrim(policy_reference)) > 0 AND length(btrim(policy_version)) > 0 AND
    cycle_type IN ('first_meaningful_response','assignment','next_meaningful_response','periodic_update',
        'resolution','closure','customer_waiting','total_elapsed') AND
    (target_seconds IS NULL OR target_seconds > 0) AND
    cbms_support_sla_thresholds_valid(warning_thresholds, target_seconds) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    (effective_until IS NULL OR effective_until > effective_from)
);
ALTER TABLE support_ticket_sla_warnings ADD CONSTRAINT support_sla_warning_shape CHECK (
    ticket_revision > 0 AND length(btrim(cycle_reference)) > 0 AND
    cycle_type IN ('first_meaningful_response','assignment','next_meaningful_response','periodic_update',
        'resolution','closure','customer_waiting','total_elapsed') AND
    length(btrim(policy_reference)) > 0 AND length(btrim(policy_version)) > 0 AND
    length(btrim(calendar_reference)) > 0 AND length(btrim(calendar_version)) > 0 AND
    calendar_timezone = 'Asia/Kolkata' AND threshold > 0 AND threshold <= 1 AND
    target_seconds > 0 AND countable_elapsed_seconds >= 0 AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_sla_policy_version_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support SLA policy versions are immutable'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_sla_policy_version_immutable
    BEFORE UPDATE OR DELETE ON support_sla_policy_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_support_sla_policy_version_guard();
CREATE FUNCTION cbms_support_sla_warning_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support SLA warnings are append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_sla_warning_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_sla_warnings
    FOR EACH ROW EXECUTE FUNCTION cbms_support_sla_warning_guard();
CREATE TRIGGER support_sla_warning_no_truncate
    BEFORE TRUNCATE ON support_ticket_sla_warnings
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_sla_warning_guard();
ALTER TABLE support_sla_policy_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_ticket_sla_warnings ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_sla_warning_no_truncate ON support_ticket_sla_warnings;
DROP TRIGGER IF EXISTS support_sla_warning_immutable ON support_ticket_sla_warnings;
DROP FUNCTION IF EXISTS cbms_support_sla_warning_guard();
DROP TRIGGER IF EXISTS support_sla_policy_version_immutable ON support_sla_policy_versions;
DROP FUNCTION IF EXISTS cbms_support_sla_policy_version_guard();
DROP FUNCTION IF EXISTS cbms_support_sla_thresholds_valid(jsonb, bigint);
SQL);
        Schema::dropIfExists('support_ticket_sla_warnings');
        Schema::dropIfExists('support_sla_policy_versions');
    }
};
