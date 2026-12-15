<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_channel_contract_history DROP CONSTRAINT communication_contract_history_shape;
ALTER TABLE communication_channel_contract_history ADD CONSTRAINT communication_contract_history_shape CHECK (
    action IN ('created', 'modified', 'published', 'discarded') AND revision > 0 AND
    to_state IN ('draft', 'published', 'discarded') AND
    (from_state IS NULL OR from_state IN ('draft', 'published', 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE OR REPLACE FUNCTION cbms_communication_contract_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Communication contract version identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN
            RAISE EXCEPTION 'Communication contract version begins in Draft';
        END IF;
        RETURN NEW;
    END IF;

    expected_action := CASE
        WHEN NEW.state = 'published' AND OLD.state = 'draft' THEN 'published'
        WHEN NEW.state = 'discarded' AND OLD.state = 'draft' THEN 'discarded'
        ELSE 'modified'
    END;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.catalogue_id IS DISTINCT FROM OLD.catalogue_id OR
       NEW.version IS DISTINCT FROM OLD.version OR OLD.state <> 'draft' OR
       (NEW.state IS DISTINCT FROM OLD.state AND NEW.state NOT IN ('published', 'discarded')) OR
       (NEW.state IS DISTINCT FROM OLD.state AND NEW.contract IS DISTINCT FROM OLD.contract) OR
       NEW.revision <> OLD.revision + 1 OR NOT EXISTS (
           SELECT 1 FROM communication_channel_contract_history h
           WHERE h.contract_version_id = OLD.id AND h.revision = NEW.revision AND h.action = expected_action
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'catalogue_id' = NEW.catalogue_id::text
             AND h.snapshot->>'version' = NEW.version::text AND h.snapshot->>'revision' = NEW.revision::text
             AND h.snapshot->>'state' = NEW.state AND (h.snapshot->'contract') = NEW.contract
       ) THEN RAISE EXCEPTION 'Invalid communication contract transition or missing history'; END IF;
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_channel_contract_versions WHERE state = 'published') THEN
        RAISE EXCEPTION 'Published communication contracts prevent lifecycle migration rollback';
    END IF;
END $$;

ALTER TABLE communication_channel_contract_history DROP CONSTRAINT communication_contract_history_shape;
ALTER TABLE communication_channel_contract_history ADD CONSTRAINT communication_contract_history_shape CHECK (
    action IN ('created', 'modified', 'discarded') AND revision > 0 AND
    to_state IN ('draft', 'published', 'discarded') AND
    (from_state IS NULL OR from_state IN ('draft', 'published', 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE OR REPLACE FUNCTION cbms_communication_contract_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Communication contract version identity is preserved'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN
            RAISE EXCEPTION 'Communication contract version begins in Draft';
        END IF;
        RETURN NEW;
    END IF;
    expected_action := CASE WHEN NEW.state = 'discarded' THEN 'discarded' ELSE 'modified' END;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.catalogue_id IS DISTINCT FROM OLD.catalogue_id OR
       NEW.version IS DISTINCT FROM OLD.version OR OLD.state <> 'draft' OR
       (NEW.state <> OLD.state AND NEW.state <> 'discarded') OR NEW.revision <> OLD.revision + 1 OR NOT EXISTS (
           SELECT 1 FROM communication_channel_contract_history h
           WHERE h.contract_version_id = OLD.id AND h.revision = NEW.revision AND h.action = expected_action
             AND h.from_state = OLD.state AND h.to_state = NEW.state
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'id' = NEW.id::text AND h.snapshot->>'catalogue_id' = NEW.catalogue_id::text
             AND h.snapshot->>'version' = NEW.version::text AND h.snapshot->>'revision' = NEW.revision::text
             AND h.snapshot->>'state' = NEW.state AND (h.snapshot->'contract') = NEW.contract
       ) THEN RAISE EXCEPTION 'Invalid communication contract transition or missing history'; END IF;
    RETURN NEW;
END $$;
SQL);
    }
};
