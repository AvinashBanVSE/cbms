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
        Schema::create('recovery_notice_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('delivery_id');
            $table->smallInteger('sequence');
            $table->string('state', 24);
            $table->string('outcome', 40)->nullable();
            $table->uuid('route_id');
            $table->integer('route_version');
            $table->uuid('connection_id');
            $table->integer('connection_version');
            $table->string('credential_reference', 150);
            $table->integer('credential_generation');
            $table->char('recipient_fingerprint', 64);
            $table->string('idempotency_key', 100)->unique();
            $table->string('attempt_reference', 150)->unique();
            $table->string('provider_reference', 150)->nullable();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['delivery_id', 'sequence']);
            $table->foreign('delivery_id')->references('id')->on('recovery_notice_deliveries')->restrictOnDelete();
        });

        Schema::create('recovery_notice_delivery_attempt_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attempt_id');
            $table->smallInteger('sequence');
            $table->string('from_state', 24)->nullable();
            $table->string('to_state', 24);
            $table->string('outcome', 40)->nullable();
            $table->string('evidence_reference', 150)->nullable();
            $table->string('reason', 64);
            $table->timestampTz('recorded_at', 6);
            $table->unique(['attempt_id', 'sequence']);
            $table->foreign('attempt_id')->references('id')->on('recovery_notice_delivery_attempts')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE recovery_notice_delivery_attempts ADD CONSTRAINT recovery_notice_attempt_shape
    CHECK (sequence > 0 AND route_version > 0 AND connection_version > 0 AND credential_generation > 0);
ALTER TABLE recovery_notice_delivery_attempts ADD CONSTRAINT recovery_notice_attempt_state_shape
    CHECK (state IN ('prepared', 'dispatching', 'awaiting_evidence', 'closed', 'cancelled')
      AND (outcome IS NULL OR outcome IN ('not_dispatched', 'confirmed_rejected', 'confirmed_non_delivery',
          'confirmed_delivered', 'accepted_without_confirmation', 'outcome_unknown', 'conflicting_evidence')));
ALTER TABLE recovery_notice_delivery_attempts ENABLE ROW LEVEL SECURITY;
ALTER TABLE recovery_notice_delivery_attempt_history ADD CONSTRAINT recovery_notice_attempt_history_shape
    CHECK (sequence > 0 AND to_state IN ('prepared', 'dispatching', 'awaiting_evidence', 'closed', 'cancelled')
      AND (outcome IS NULL OR outcome IN ('not_dispatched', 'confirmed_rejected', 'confirmed_non_delivery',
          'confirmed_delivered', 'accepted_without_confirmation', 'outcome_unknown', 'conflicting_evidence'))
      AND ((from_state IS NULL AND to_state = 'prepared' AND outcome IS NULL AND reason = 'attempt_prepared')
        OR (from_state = 'prepared' AND to_state = 'dispatching' AND outcome IS NULL AND reason = 'dispatch_admitted')
        OR (from_state = 'dispatching' AND to_state = 'awaiting_evidence'
            AND outcome IN ('accepted_without_confirmation', 'outcome_unknown'))
        OR (from_state = 'dispatching' AND to_state = 'closed' AND outcome = 'confirmed_rejected')
        OR (from_state = 'awaiting_evidence' AND to_state = 'closed'
            AND outcome IN ('confirmed_delivered', 'confirmed_non_delivery'))
        OR (from_state IN ('awaiting_evidence', 'closed') AND to_state = from_state
            AND outcome IN ('outcome_unknown', 'conflicting_evidence'))
        OR (from_state = 'prepared' AND to_state = 'cancelled' AND outcome = 'not_dispatched')));
ALTER TABLE recovery_notice_delivery_attempt_history ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_recovery_notice_attempt_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Recovery Notice Attempt history is append only'; END IF;
    IF NOT EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
        AND a.state = NEW.to_state
        AND (NEW.evidence_reference IS NULL OR a.provider_reference = NEW.evidence_reference)) THEN
        RAISE EXCEPTION 'Recovery Notice Attempt history requires its exact current attempt';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER recovery_notice_attempt_history_guard
    BEFORE INSERT OR UPDATE OR DELETE ON recovery_notice_delivery_attempt_history
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_attempt_history_guard();
CREATE TRIGGER recovery_notice_attempt_history_no_truncate
    BEFORE TRUNCATE ON recovery_notice_delivery_attempt_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_recovery_notice_attempt_history_guard();

CREATE FUNCTION cbms_recovery_notice_attempt_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'prepared' OR NEW.outcome IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM recovery_notice_deliveries d WHERE d.id = NEW.delivery_id
              AND d.state = 'pending' AND d.purpose = 'security.recovery_notice' AND d.channel = 'email'
        ) OR EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.delivery_id = NEW.delivery_id
              AND (a.state <> 'closed' OR a.outcome NOT IN ('confirmed_rejected', 'confirmed_non_delivery'))) THEN
            RAISE EXCEPTION 'Recovery Notice Attempt requires an eligible exact Pending Delivery';
        END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF OLD.id IS DISTINCT FROM NEW.id OR OLD.delivery_id IS DISTINCT FROM NEW.delivery_id
          OR OLD.sequence IS DISTINCT FROM NEW.sequence OR OLD.route_id IS DISTINCT FROM NEW.route_id
          OR OLD.route_version IS DISTINCT FROM NEW.route_version OR OLD.connection_id IS DISTINCT FROM NEW.connection_id
          OR OLD.connection_version IS DISTINCT FROM NEW.connection_version
          OR OLD.credential_reference IS DISTINCT FROM NEW.credential_reference
          OR OLD.credential_generation IS DISTINCT FROM NEW.credential_generation
          OR OLD.recipient_fingerprint IS DISTINCT FROM NEW.recipient_fingerprint
          OR OLD.idempotency_key IS DISTINCT FROM NEW.idempotency_key
          OR OLD.attempt_reference IS DISTINCT FROM NEW.attempt_reference
          OR NOT ((OLD.state = 'prepared' AND NEW.state = 'dispatching' AND NEW.outcome IS NULL)
            OR (OLD.state = 'prepared' AND NEW.state = 'cancelled' AND NEW.outcome = 'not_dispatched')
            OR (OLD.state = 'dispatching' AND NEW.state = 'awaiting_evidence'
                AND NEW.outcome IN ('accepted_without_confirmation', 'outcome_unknown'))
            OR (OLD.state = 'dispatching' AND NEW.state = 'closed' AND NEW.outcome = 'confirmed_rejected')
            OR (OLD.state = 'awaiting_evidence' AND NEW.state = 'closed'
                AND NEW.outcome IN ('confirmed_delivered', 'confirmed_non_delivery'))) THEN
            RAISE EXCEPTION 'Recovery Notice Attempt has an invalid or immutable-field transition';
        END IF;
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Recovery Notice Attempt cannot be deleted';
END $$;
CREATE TRIGGER recovery_notice_attempt_guard
    BEFORE INSERT OR UPDATE OR DELETE ON recovery_notice_delivery_attempts
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_attempt_guard();
CREATE TRIGGER recovery_notice_attempt_no_truncate
    BEFORE TRUNCATE ON recovery_notice_delivery_attempts
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_recovery_notice_attempt_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS recovery_notice_attempt_no_truncate ON recovery_notice_delivery_attempts;
DROP TRIGGER IF EXISTS recovery_notice_attempt_guard ON recovery_notice_delivery_attempts;
DROP FUNCTION IF EXISTS cbms_recovery_notice_attempt_guard();
DROP TRIGGER IF EXISTS recovery_notice_attempt_history_no_truncate ON recovery_notice_delivery_attempt_history;
DROP TRIGGER IF EXISTS recovery_notice_attempt_history_guard ON recovery_notice_delivery_attempt_history;
DROP FUNCTION IF EXISTS cbms_recovery_notice_attempt_history_guard();
SQL);
        Schema::dropIfExists('recovery_notice_delivery_attempt_history');
        Schema::dropIfExists('recovery_notice_delivery_attempts');
    }
};
