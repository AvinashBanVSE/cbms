<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE recovery_notice_delivery_history DROP CONSTRAINT recovery_notice_delivery_history_shape;
ALTER TABLE recovery_notice_delivery_history ADD CONSTRAINT recovery_notice_delivery_history_shape
    CHECK (sequence > 0 AND to_state IN ('pending', 'processing', 'awaiting_evidence', 'completed', 'suppressed', 'failed')
      AND ((sequence = 1 AND from_state IS NULL AND to_state = 'pending' AND attempt_id IS NULL AND reason = 'intent_created')
        OR (from_state = 'pending' AND to_state = 'suppressed' AND attempt_id IS NULL
            AND reason IN ('eligible_email_unavailable', 'qualified_route_unavailable'))
        OR (from_state = 'pending' AND to_state = 'processing' AND attempt_id IS NOT NULL AND reason = 'dispatch_admitted')
        OR (from_state = 'processing' AND to_state = 'awaiting_evidence' AND attempt_id IS NOT NULL
            AND reason IN ('provider_accepted', 'provider_outcome_unknown'))
        OR (from_state = 'processing' AND to_state = 'failed' AND attempt_id IS NOT NULL AND reason = 'provider_rejected')
        OR (from_state = 'awaiting_evidence' AND to_state = 'completed' AND attempt_id IS NOT NULL AND reason = 'delivery_confirmed')
        OR (from_state = 'awaiting_evidence' AND to_state = 'failed' AND attempt_id IS NOT NULL AND reason = 'provider_non_delivery')));

CREATE OR REPLACE FUNCTION cbms_recovery_notice_delivery_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Recovery Notice Delivery history is append only'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM recovery_notice_deliveries d
        WHERE d.id = NEW.delivery_id AND d.intent_id = NEW.intent_id AND d.account_id = NEW.account_id
          AND d.purpose = 'security.recovery_notice' AND d.channel = 'email'
          AND ((NEW.from_state IS NULL AND NEW.to_state = 'pending' AND d.state = 'pending' AND NEW.attempt_id IS NULL)
            OR (NEW.from_state = 'pending' AND NEW.to_state = 'suppressed' AND d.state = 'pending' AND NEW.attempt_id IS NULL
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_outcomes o WHERE o.intent_id = NEW.intent_id
                    AND o.account_id = NEW.account_id AND o.purpose = d.purpose AND o.channel = d.channel
                    AND o.result = 'not_dispatched' AND o.reason = NEW.reason))
            OR (NEW.from_state = 'pending' AND NEW.to_state = 'processing' AND d.state = 'pending'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND a.state = 'dispatching'))
            OR (NEW.from_state = 'processing' AND NEW.to_state IN ('awaiting_evidence', 'failed') AND d.state = 'processing'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND ((NEW.to_state = 'awaiting_evidence' AND a.state = 'awaiting_evidence'
                        AND a.outcome IN ('accepted_without_confirmation', 'outcome_unknown'))
                      OR (NEW.to_state = 'failed' AND a.state = 'closed' AND a.outcome = 'confirmed_rejected'))))
            OR (NEW.from_state = 'awaiting_evidence' AND NEW.to_state = 'completed' AND d.state = 'awaiting_evidence'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND a.state = 'closed' AND a.outcome = 'confirmed_delivered'))
            OR (NEW.from_state = 'awaiting_evidence' AND NEW.to_state = 'failed' AND d.state = 'awaiting_evidence'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND a.state = 'closed' AND a.outcome = 'confirmed_non_delivery')))
    ) THEN RAISE EXCEPTION 'Recovery Notice Delivery history requires its exact current Attempt transition'; END IF;
    RETURN NEW;
END $$;

ALTER TABLE recovery_notice_deliveries DROP CONSTRAINT recovery_notice_delivery_shape;
ALTER TABLE recovery_notice_deliveries ADD CONSTRAINT recovery_notice_delivery_shape
    CHECK (purpose = 'security.recovery_notice' AND channel = 'email'
      AND state IN ('pending', 'processing', 'awaiting_evidence', 'completed', 'suppressed', 'failed')
      AND ((state = 'suppressed' AND suppression_reason IN ('eligible_email_unavailable', 'qualified_route_unavailable'))
        OR (state <> 'suppressed' AND suppression_reason IS NULL)));

CREATE OR REPLACE FUNCTION cbms_recovery_notice_delivery_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'pending' OR NEW.suppression_reason IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM required_recovery_communication_intents i
            WHERE i.id = NEW.intent_id AND i.account_id = NEW.account_id AND i.message_purpose = NEW.purpose
        ) THEN RAISE EXCEPTION 'Recovery Notice Delivery must begin Pending for its exact intent and Account'; END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF NEW.id IS DISTINCT FROM OLD.id OR NEW.intent_id IS DISTINCT FROM OLD.intent_id
          OR NEW.account_id IS DISTINCT FROM OLD.account_id OR NEW.purpose IS DISTINCT FROM OLD.purpose
          OR NEW.channel IS DISTINCT FROM OLD.channel OR NEW.created_at IS DISTINCT FROM OLD.created_at
          OR NOT EXISTS (SELECT 1 FROM recovery_notice_delivery_history h WHERE h.delivery_id = NEW.id
              AND h.intent_id = NEW.intent_id AND h.account_id = NEW.account_id
              AND h.from_state = OLD.state AND h.to_state = NEW.state
              AND ((NEW.state = 'suppressed' AND h.reason = NEW.suppression_reason) OR NEW.state <> 'suppressed'))
          OR NOT ((OLD.state = 'pending' AND NEW.state IN ('processing', 'suppressed'))
            OR (OLD.state = 'processing' AND NEW.state IN ('awaiting_evidence', 'failed'))
            OR (OLD.state = 'awaiting_evidence' AND NEW.state IN ('completed', 'failed'))) THEN
            RAISE EXCEPTION 'Recovery Notice Delivery has an invalid transition or missing exact history';
        END IF;
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Recovery Notice Delivery history is append only';
END $$;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE recovery_notice_delivery_history DROP CONSTRAINT recovery_notice_delivery_history_shape;
ALTER TABLE recovery_notice_delivery_history ADD CONSTRAINT recovery_notice_delivery_history_shape
    CHECK (sequence > 0 AND to_state IN ('pending', 'processing', 'awaiting_evidence', 'completed', 'suppressed', 'failed')
      AND ((sequence = 1 AND from_state IS NULL AND to_state = 'pending' AND attempt_id IS NULL AND reason = 'intent_created')
        OR (from_state = 'pending' AND to_state = 'suppressed' AND attempt_id IS NULL
            AND reason IN ('eligible_email_unavailable', 'qualified_route_unavailable'))
        OR (from_state = 'pending' AND to_state = 'processing' AND attempt_id IS NOT NULL AND reason = 'dispatch_admitted')
        OR (from_state = 'processing' AND to_state = 'awaiting_evidence' AND attempt_id IS NOT NULL
            AND reason IN ('provider_accepted', 'provider_outcome_unknown'))
        OR (from_state = 'processing' AND to_state = 'failed' AND attempt_id IS NOT NULL AND reason = 'provider_rejected')
        OR (from_state = 'awaiting_evidence' AND to_state = 'completed' AND attempt_id IS NOT NULL AND reason = 'delivery_confirmed')));

CREATE OR REPLACE FUNCTION cbms_recovery_notice_delivery_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Recovery Notice Delivery history is append only'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM recovery_notice_deliveries d
        WHERE d.id = NEW.delivery_id AND d.intent_id = NEW.intent_id AND d.account_id = NEW.account_id
          AND d.purpose = 'security.recovery_notice' AND d.channel = 'email'
          AND ((NEW.from_state IS NULL AND NEW.to_state = 'pending' AND d.state = 'pending' AND NEW.attempt_id IS NULL)
            OR (NEW.from_state = 'pending' AND NEW.to_state = 'suppressed' AND d.state = 'pending' AND NEW.attempt_id IS NULL
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_outcomes o WHERE o.intent_id = NEW.intent_id
                    AND o.account_id = NEW.account_id AND o.purpose = d.purpose AND o.channel = d.channel
                    AND o.result = 'not_dispatched' AND o.reason = NEW.reason))
            OR (NEW.from_state = 'pending' AND NEW.to_state = 'processing' AND d.state = 'pending'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND a.state = 'dispatching'))
            OR (NEW.from_state = 'processing' AND NEW.to_state IN ('awaiting_evidence', 'failed') AND d.state = 'processing'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND ((NEW.to_state = 'awaiting_evidence' AND a.state = 'awaiting_evidence'
                        AND a.outcome IN ('accepted_without_confirmation', 'outcome_unknown'))
                      OR (NEW.to_state = 'failed' AND a.state = 'closed' AND a.outcome = 'confirmed_rejected'))))
            OR (NEW.from_state = 'awaiting_evidence' AND NEW.to_state = 'completed' AND d.state = 'awaiting_evidence'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.id = NEW.attempt_id
                    AND a.delivery_id = d.id AND a.state = 'closed' AND a.outcome = 'confirmed_delivered')))
    ) THEN RAISE EXCEPTION 'Recovery Notice Delivery history requires its exact current Attempt transition'; END IF;
    RETURN NEW;
END $$;

ALTER TABLE recovery_notice_deliveries DROP CONSTRAINT recovery_notice_delivery_shape;
ALTER TABLE recovery_notice_deliveries ADD CONSTRAINT recovery_notice_delivery_shape
    CHECK (purpose = 'security.recovery_notice' AND channel = 'email'
      AND state IN ('pending', 'processing', 'awaiting_evidence', 'completed', 'suppressed', 'failed')
      AND ((state = 'suppressed' AND suppression_reason IN ('eligible_email_unavailable', 'qualified_route_unavailable'))
        OR (state <> 'suppressed' AND suppression_reason IS NULL)));

CREATE OR REPLACE FUNCTION cbms_recovery_notice_delivery_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'pending' OR NEW.suppression_reason IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM required_recovery_communication_intents i
            WHERE i.id = NEW.intent_id AND i.account_id = NEW.account_id AND i.message_purpose = NEW.purpose
        ) THEN RAISE EXCEPTION 'Recovery Notice Delivery must begin Pending for its exact intent and Account'; END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF NEW.id IS DISTINCT FROM OLD.id OR NEW.intent_id IS DISTINCT FROM OLD.intent_id
          OR NEW.account_id IS DISTINCT FROM OLD.account_id OR NEW.purpose IS DISTINCT FROM OLD.purpose
          OR NEW.channel IS DISTINCT FROM OLD.channel OR NEW.created_at IS DISTINCT FROM OLD.created_at
          OR NOT EXISTS (SELECT 1 FROM recovery_notice_delivery_history h WHERE h.delivery_id = NEW.id
              AND h.intent_id = NEW.intent_id AND h.account_id = NEW.account_id
              AND h.from_state = OLD.state AND h.to_state = NEW.state
              AND ((NEW.state = 'suppressed' AND h.reason = NEW.suppression_reason) OR NEW.state <> 'suppressed'))
          OR NOT ((OLD.state = 'pending' AND NEW.state IN ('processing', 'suppressed'))
            OR (OLD.state = 'processing' AND NEW.state IN ('awaiting_evidence', 'failed'))
            OR (OLD.state = 'awaiting_evidence' AND NEW.state = 'completed')) THEN
            RAISE EXCEPTION 'Recovery Notice Delivery has an invalid transition or missing exact history';
        END IF;
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Recovery Notice Delivery history is append only';
END $$;
SQL);
    }
};
