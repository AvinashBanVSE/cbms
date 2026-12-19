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
        Schema::create('required_recovery_communication_intents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('outbox_event_id')->unique();
            $table->uuid('account_id');
            $table->uuid('recovery_flow_id');
            $table->string('recovery_purpose', 32);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('outbox_event_id')->references('id')->on('durable_outbox')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('recovery_flow_id')->references('id')->on('restricted_security_flows')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE required_recovery_communication_intents ADD CONSTRAINT required_recovery_communication_purpose
    CHECK (recovery_purpose IN ('admin-password', 'admin-authenticator', 'admin-combined'));
ALTER TABLE required_recovery_communication_intents ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_required_recovery_communication_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE event_payload jsonb;
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Required recovery communication intent is append only'; END IF;
    SELECT payload INTO event_payload FROM durable_outbox
    WHERE id = NEW.outbox_event_id AND owner = 'security' AND event = 'security.recovery_completed';
    IF event_payload IS NULL OR event_payload->>'account' IS DISTINCT FROM NEW.account_id::text OR
       event_payload->>'flow' IS DISTINCT FROM NEW.recovery_flow_id::text OR
       event_payload->>'purpose' IS DISTINCT FROM NEW.recovery_purpose THEN
        RAISE EXCEPTION 'Recovery communication intent must bind its exact completion event';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER required_recovery_communication_guard
    BEFORE INSERT OR UPDATE OR DELETE ON required_recovery_communication_intents
    FOR EACH ROW EXECUTE FUNCTION cbms_required_recovery_communication_guard();
CREATE TRIGGER required_recovery_communication_no_truncate
    BEFORE TRUNCATE ON required_recovery_communication_intents
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_required_recovery_communication_guard();

CREATE FUNCTION cbms_required_recovery_communication_commit_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM durable_outbox o
        JOIN execution_attempts a ON a.id = o.attempt_id
        JOIN mandatory_audit u ON u.attempt_id = a.id
        WHERE o.id = NEW.outbox_event_id AND o.owner = 'security' AND o.event = 'security.recovery_completed'
          AND a.owner = 'security' AND a.operation = 'security.recovery_completed' AND a.context_key = NEW.account_id::text
          AND a.request_key = NEW.recovery_flow_id::text AND a.outcome_key = NEW.recovery_flow_id::text AND a.status = 'committed'
          AND u.owner = 'security' AND u.event = 'security.recovery_completed' AND u.context_key = NEW.account_id::text
          AND u.facts->>'account' = NEW.account_id::text AND u.facts->>'flow' = NEW.recovery_flow_id::text
          AND u.facts->>'purpose' = NEW.recovery_purpose
    ) THEN RAISE EXCEPTION 'Recovery communication intent requires its committed event and audit'; END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER required_recovery_communication_commit_guard
    AFTER INSERT ON required_recovery_communication_intents DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION cbms_required_recovery_communication_commit_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS required_recovery_communication_no_truncate ON required_recovery_communication_intents;
DROP TRIGGER IF EXISTS required_recovery_communication_commit_guard ON required_recovery_communication_intents;
DROP FUNCTION IF EXISTS cbms_required_recovery_communication_commit_guard();
DROP TRIGGER IF EXISTS required_recovery_communication_guard ON required_recovery_communication_intents;
DROP FUNCTION IF EXISTS cbms_required_recovery_communication_guard();
SQL);
        Schema::dropIfExists('required_recovery_communication_intents');
    }
};
