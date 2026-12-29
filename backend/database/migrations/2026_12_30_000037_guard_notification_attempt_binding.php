<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_notification_delivery_attempt_binding_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF OLD.id IS DISTINCT FROM NEW.id OR OLD.delivery_id IS DISTINCT FROM NEW.delivery_id
          OR OLD.sequence IS DISTINCT FROM NEW.sequence OR OLD.route_reference IS DISTINCT FROM NEW.route_reference
          OR OLD.route_version IS DISTINCT FROM NEW.route_version
          OR OLD.route_context_kind IS DISTINCT FROM NEW.route_context_kind
          OR OLD.route_context_id IS DISTINCT FROM NEW.route_context_id
          OR OLD.connection_reference IS DISTINCT FROM NEW.connection_reference
          OR OLD.connection_version IS DISTINCT FROM NEW.connection_version
          OR OLD.credential_reference IS DISTINCT FROM NEW.credential_reference
          OR OLD.credential_generation IS DISTINCT FROM NEW.credential_generation
          OR OLD.sender_identity_reference IS DISTINCT FROM NEW.sender_identity_reference
          OR OLD.idempotency_key IS DISTINCT FROM NEW.idempotency_key
          OR OLD.attempt_reference IS DISTINCT FROM NEW.attempt_reference THEN
            RAISE EXCEPTION 'Notification delivery attempt binding is immutable';
        END IF;
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Notification delivery attempt cannot be deleted or truncated';
END $$;
CREATE TRIGGER communication_notification_delivery_attempt_binding_guard
    BEFORE UPDATE OR DELETE ON communication_notification_delivery_attempts
    FOR EACH ROW EXECUTE FUNCTION cbms_notification_delivery_attempt_binding_guard();
CREATE TRIGGER communication_notification_delivery_attempt_binding_no_truncate
    BEFORE TRUNCATE ON communication_notification_delivery_attempts
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_delivery_attempt_binding_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_delivery_attempt_binding_no_truncate ON communication_notification_delivery_attempts;
DROP TRIGGER IF EXISTS communication_notification_delivery_attempt_binding_guard ON communication_notification_delivery_attempts;
DROP FUNCTION IF EXISTS cbms_notification_delivery_attempt_binding_guard();
SQL);
    }
};
