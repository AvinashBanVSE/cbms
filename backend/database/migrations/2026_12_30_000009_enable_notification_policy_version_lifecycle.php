<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_policy_version_history DROP CONSTRAINT communication_notification_policy_version_history_shape;
ALTER TABLE communication_notification_policy_version_history ADD CONSTRAINT communication_notification_policy_version_history_shape CHECK (
    action IN ('created', 'published', 'discarded') AND revision > 0 AND to_state IN ('draft', 'published', 'discarded') AND
    ((action = 'created' AND from_state IS NULL AND to_state = 'draft') OR
     (action = 'published' AND from_state = 'draft' AND to_state = 'published') OR
     (action = 'discarded' AND from_state = 'draft' AND to_state = 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE OR REPLACE FUNCTION cbms_notification_policy_draft_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_TABLE_NAME = 'communication_notification_policies' THEN
        IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification policy lifecycle is not implemented'; END IF;
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN RAISE EXCEPTION 'Notification policy begins in Draft'; END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN RAISE EXCEPTION 'Notification policy version begins in Draft'; END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Notification policy versions are immutable'; END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.policy_id IS DISTINCT FROM OLD.policy_id OR
       NEW.version IS DISTINCT FROM OLD.version OR NEW.configuration IS DISTINCT FROM OLD.configuration OR
       NEW.created_at IS DISTINCT FROM OLD.created_at OR NEW.revision <> OLD.revision + 1 OR
       NOT ((OLD.state = 'draft' AND NEW.state IN ('published', 'discarded'))) OR NOT EXISTS (
           SELECT 1 FROM communication_notification_policy_version_history h
           WHERE h.version_id = OLD.id AND h.revision = NEW.revision
             AND h.action = CASE WHEN NEW.state = 'published' THEN 'published' ELSE 'discarded' END
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'policy_id' = NEW.policy_id::text AND h.snapshot->>'version_id' = NEW.id::text
             AND h.snapshot->>'version' = NEW.version::text AND h.snapshot->>'revision' = NEW.revision::text
             AND h.snapshot->>'state' = NEW.state AND (h.snapshot->'configuration') = NEW.configuration
       ) THEN RAISE EXCEPTION 'Invalid notification policy version transition or missing history';
    END IF;
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_policy_version_history DROP CONSTRAINT communication_notification_policy_version_history_shape;
ALTER TABLE communication_notification_policy_version_history ADD CONSTRAINT communication_notification_policy_version_history_shape CHECK (
    action = 'created' AND revision > 0 AND to_state = 'draft' AND from_state IS NULL AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE OR REPLACE FUNCTION cbms_notification_policy_draft_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification policy Drafts are immutable until their governed lifecycle is implemented'; END IF;
    IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN RAISE EXCEPTION 'Notification policy begins in Draft'; END IF;
    RETURN NEW;
END $$;
SQL);
    }
};
