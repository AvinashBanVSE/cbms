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
        Schema::create('communication_notification_delivery_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attempt_id');
            $table->string('evidence_type', 40);
            $table->string('evidence_reference', 200);
            $table->string('provider_reference', 180)->nullable();
            $table->timestampTz('observed_at', 6);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('attempt_id')->references('id')
                ->on('communication_notification_delivery_attempts')->restrictOnDelete();
            $table->unique(['attempt_id', 'evidence_type', 'evidence_reference']);
            $table->index(['attempt_id', 'observed_at']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_delivery_evidence ADD CONSTRAINT communication_notification_delivery_evidence_shape CHECK (
    evidence_type IN ('dispatch_submitted','provider_accepted','provider_rejected','confirmed_delivered',
        'confirmed_non_delivery','internal_persistence_confirmed','outcome_unknown','conflicting') AND
    length(btrim(evidence_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0 AND jsonb_typeof(snapshot) = 'object'
);
CREATE FUNCTION cbms_notification_delivery_evidence_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification delivery evidence is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_delivery_evidence_immutable BEFORE UPDATE OR DELETE ON communication_notification_delivery_evidence
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_delivery_evidence_guard();
CREATE TRIGGER communication_notification_delivery_evidence_no_truncate BEFORE TRUNCATE ON communication_notification_delivery_evidence
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_delivery_evidence_guard();
ALTER TABLE communication_notification_delivery_evidence ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_delivery_evidence_no_truncate ON communication_notification_delivery_evidence;
DROP TRIGGER IF EXISTS communication_notification_delivery_evidence_immutable ON communication_notification_delivery_evidence;
DROP FUNCTION IF EXISTS cbms_notification_delivery_evidence_guard();
SQL);
        Schema::dropIfExists('communication_notification_delivery_evidence');
    }
};
