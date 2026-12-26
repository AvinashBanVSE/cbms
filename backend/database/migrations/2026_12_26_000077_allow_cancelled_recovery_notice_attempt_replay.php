<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_recovery_notice_attempt_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'prepared' OR NEW.outcome IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM recovery_notice_deliveries d WHERE d.id = NEW.delivery_id
              AND d.state = 'pending' AND d.purpose = 'security.recovery_notice' AND d.channel = 'email'
        ) OR EXISTS (SELECT 1 FROM recovery_notice_delivery_attempts a WHERE a.delivery_id = NEW.delivery_id
              AND NOT ((a.state = 'closed' AND a.outcome IN ('confirmed_rejected', 'confirmed_non_delivery'))
                OR (a.state = 'cancelled' AND a.outcome = 'not_dispatched'))) THEN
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_recovery_notice_attempt_guard() RETURNS trigger LANGUAGE plpgsql AS $$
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
SQL);
    }
};
