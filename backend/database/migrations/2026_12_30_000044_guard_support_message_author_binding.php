<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_support_ticket_message_author_binding_guard()
RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE participant_ticket uuid;
DECLARE participant_role text;
DECLARE participant_purpose text;
DECLARE participant_revoked timestamptz;
BEGIN
    IF NEW.author_participant_id IS NULL THEN
        RETURN NEW;
    END IF;
    SELECT p.ticket_id, p.participant_role, p.purpose, p.revoked_at
      INTO participant_ticket, participant_role, participant_purpose, participant_revoked
      FROM support_ticket_participants AS p
     WHERE p.id = NEW.author_participant_id;
    IF NOT FOUND OR participant_ticket <> NEW.ticket_id
       OR participant_role IS DISTINCT FROM NEW.author_participant_role
       OR participant_purpose IS DISTINCT FROM 'support.conversation'
       OR participant_revoked IS NOT NULL
       OR NEW.projection <> 'customer_reply' THEN
        RAISE EXCEPTION 'Support message author participant binding is unavailable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_ticket_message_author_binding_guard
    BEFORE INSERT ON support_ticket_messages
    FOR EACH ROW EXECUTE FUNCTION cbms_support_ticket_message_author_binding_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_ticket_message_author_binding_guard ON support_ticket_messages;
DROP FUNCTION IF EXISTS cbms_support_ticket_message_author_binding_guard();
SQL);
    }
};
