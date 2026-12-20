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
        Schema::create('recovery_notice_delivery_outcomes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('intent_id')->unique();
            $table->uuid('account_id');
            $table->uuid('attempt_id')->unique();
            $table->string('purpose', 64);
            $table->string('channel', 16);
            $table->string('result', 32);
            $table->string('reason', 64);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('intent_id')->references('id')->on('required_recovery_communication_intents')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('attempt_id')->references('id')->on('execution_attempts')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE recovery_notice_delivery_outcomes ADD CONSTRAINT recovery_notice_delivery_outcome_shape
    CHECK (purpose = 'security.recovery_notice' AND channel = 'email' AND result = 'not_dispatched'
       AND reason IN ('eligible_email_unavailable', 'qualified_route_unavailable'));
ALTER TABLE recovery_notice_delivery_outcomes ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_recovery_notice_delivery_outcome_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Recovery Notice delivery outcome is append only'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM required_recovery_communication_intents i
        WHERE i.id = NEW.intent_id AND i.account_id = NEW.account_id AND i.message_purpose = NEW.purpose
    ) THEN RAISE EXCEPTION 'Recovery Notice outcome must bind its exact intent and Account'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM execution_attempts a
        WHERE a.id = NEW.attempt_id AND a.owner = 'security'
          AND a.operation = 'security.recovery_notice_not_dispatched'
          AND a.context_key = NEW.account_id::text AND a.request_key = NEW.intent_id::text
          AND a.status = 'pending'
    ) THEN RAISE EXCEPTION 'Recovery Notice outcome requires its exact pending operation'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER recovery_notice_delivery_outcome_guard
    BEFORE INSERT OR UPDATE OR DELETE ON recovery_notice_delivery_outcomes
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_delivery_outcome_guard();
CREATE TRIGGER recovery_notice_delivery_outcome_no_truncate
    BEFORE TRUNCATE ON recovery_notice_delivery_outcomes
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_recovery_notice_delivery_outcome_guard();

CREATE FUNCTION cbms_recovery_notice_delivery_outcome_commit_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM execution_attempts a
        JOIN mandatory_audit u ON u.attempt_id = a.id
        JOIN durable_outbox o ON o.attempt_id = a.id
        WHERE a.id = NEW.attempt_id AND a.owner = 'security'
          AND a.operation = 'security.recovery_notice_not_dispatched'
          AND a.context_key = NEW.account_id::text AND a.request_key = NEW.intent_id::text
          AND a.status = 'committed' AND a.outcome_key = NEW.intent_id::text
          AND u.owner = 'security' AND u.event = a.operation AND u.context_key = NEW.account_id::text
          AND u.facts->>'account' = NEW.account_id::text AND u.facts->>'intent' = NEW.intent_id::text
          AND u.facts->>'result' = NEW.result AND u.facts->>'reason' = NEW.reason
          AND o.owner = 'security' AND o.event = a.operation
          AND o.payload = jsonb_build_object('account', NEW.account_id::text, 'intent', NEW.intent_id::text)
    ) THEN RAISE EXCEPTION 'Recovery Notice outcome requires its committed exact audit and outbox'; END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER recovery_notice_delivery_outcome_commit_guard
    AFTER INSERT ON recovery_notice_delivery_outcomes DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_delivery_outcome_commit_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS recovery_notice_delivery_outcome_commit_guard ON recovery_notice_delivery_outcomes;
DROP FUNCTION IF EXISTS cbms_recovery_notice_delivery_outcome_commit_guard();
DROP TRIGGER IF EXISTS recovery_notice_delivery_outcome_no_truncate ON recovery_notice_delivery_outcomes;
DROP TRIGGER IF EXISTS recovery_notice_delivery_outcome_guard ON recovery_notice_delivery_outcomes;
DROP FUNCTION IF EXISTS cbms_recovery_notice_delivery_outcome_guard();
SQL);
        Schema::dropIfExists('recovery_notice_delivery_outcomes');
    }
};
