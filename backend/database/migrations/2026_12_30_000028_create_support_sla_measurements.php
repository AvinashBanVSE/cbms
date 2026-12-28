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
        Schema::create('support_ticket_sla_measurements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->unsignedBigInteger('ticket_revision');
            $table->string('cycle_reference', 150);
            $table->string('cycle_type', 40);
            $table->string('outcome', 20);
            $table->string('policy_reference', 150);
            $table->string('policy_version', 80);
            $table->string('calendar_reference', 150);
            $table->string('calendar_version', 80);
            $table->string('calendar_timezone', 80);
            $table->timestampTz('event_at', 6);
            $table->unsignedBigInteger('elapsed_seconds')->nullable();
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'cycle_reference', 'event_at']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_ticket_sla_measurements ADD CONSTRAINT support_ticket_sla_measurement_shape CHECK (
    ticket_revision > 0 AND length(btrim(cycle_reference)) > 0 AND
    cycle_type IN ('first_meaningful_response','assignment','next_meaningful_response','periodic_update',
        'resolution','closure','customer_waiting','total_elapsed') AND
    outcome IN ('started','met','breached','cancelled','unknown') AND
    length(btrim(policy_reference)) > 0 AND length(btrim(policy_version)) > 0 AND
    length(btrim(calendar_reference)) > 0 AND length(btrim(calendar_version)) > 0 AND
    calendar_timezone = 'Asia/Kolkata' AND
    (elapsed_seconds IS NULL OR elapsed_seconds >= 0) AND
    (outcome NOT IN ('met','breached') OR elapsed_seconds IS NOT NULL) AND
    (outcome <> 'started' OR elapsed_seconds IS NULL) AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_ticket_sla_measurement_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support SLA measurements are append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_sla_measurement_immutable
    BEFORE UPDATE OR DELETE ON support_ticket_sla_measurements
    FOR EACH ROW EXECUTE FUNCTION cbms_support_ticket_sla_measurement_guard();
CREATE TRIGGER support_ticket_sla_measurement_no_truncate
    BEFORE TRUNCATE ON support_ticket_sla_measurements
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_ticket_sla_measurement_guard();
ALTER TABLE support_ticket_sla_measurements ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_sla_measurement_no_truncate ON support_ticket_sla_measurements;
DROP TRIGGER IF EXISTS support_ticket_sla_measurement_immutable ON support_ticket_sla_measurements;
DROP FUNCTION IF EXISTS cbms_support_ticket_sla_measurement_guard();
SQL);
        Schema::dropIfExists('support_ticket_sla_measurements');
    }
};
