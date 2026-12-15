<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_provider_configurations DROP CONSTRAINT communication_provider_config_shape;
ALTER TABLE communication_provider_configuration_history DROP CONSTRAINT communication_provider_history_shape;
ALTER TABLE communication_provider_configurations ADD CONSTRAINT communication_provider_config_shape CHECK (
    configuration_type IN ('provider_definition', 'provider_connection', 'sender_identity', 'external_registration', 'route') AND
    owner_kind IN ('main', 'provider', 'organization', 'distributor', 'shop') AND
    context_kind IN ('main', 'provider', 'organization', 'distributor', 'shop') AND
    state IN ('draft', 'active', 'inactive', 'archived') AND version > 0 AND
    semantic_key ~ '^[a-z][a-z0-9_.:@-]{0,149}$' AND
    (purpose IS NULL OR purpose ~ '^[a-z][a-z0-9_.-]{0,99}$') AND
    (channel IS NULL OR channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push')) AND
    jsonb_typeof(details) = 'object' AND NOT cbms_communication_contains_protected_key(details) AND
    NOT cbms_communication_contains_external_uri(details) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    (
        (configuration_type = 'provider_definition' AND owner_kind = 'main' AND context_kind = 'main' AND owner_id = context_id
            AND channel IS NULL AND purpose IS NULL AND provider_definition_id IS NULL AND connection_id IS NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL
            AND details ?& ARRAY['identity', 'version', 'channel_capabilities']
            AND jsonb_typeof(details->'identity') = 'string' AND jsonb_typeof(details->'version') = 'number'
            AND jsonb_typeof(details->'channel_capabilities') = 'object'
            AND semantic_key = COALESCE(details->>'identity', '') || '@' || COALESCE(details->>'version', '')) OR
        (configuration_type = 'provider_connection' AND provider_definition_id IS NOT NULL AND connection_id IS NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL AND channel IS NULL AND purpose IS NULL
            AND details ? 'external_account_reference' AND (details - 'external_account_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'external_account_reference') = 'string'
            AND details->>'external_account_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'sender_identity' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL AND channel IS NOT NULL AND purpose IS NOT NULL
            AND details ? 'external_identity_reference' AND (details - 'external_identity_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'external_identity_reference') = 'string'
            AND details->>'external_identity_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'external_registration' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND external_registration_id IS NULL AND channel_contract_version_id IS NULL AND channel_contract_revision IS NULL
            AND channel IS NOT NULL AND purpose IS NOT NULL
            AND details ? 'registration_reference' AND (details - 'registration_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'registration_reference') = 'string'
            AND details->>'registration_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'route' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND sender_identity_id IS NOT NULL AND channel_contract_version_id IS NOT NULL AND channel_contract_revision IS NOT NULL
            AND channel IS NOT NULL AND purpose IS NOT NULL
            AND details ? 'priority' AND (details - 'priority') = '{}'::jsonb
            AND jsonb_typeof(details->'priority') = 'number' AND details->>'priority' ~ '^[1-9][0-9]*$')
    )
);

ALTER TABLE communication_provider_configuration_history ADD CONSTRAINT communication_provider_history_shape CHECK (
    version > 0 AND jsonb_typeof(snapshot) = 'object' AND
    NOT cbms_communication_contains_protected_key(snapshot) AND
    NOT cbms_communication_contains_external_uri(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0 AND
    (
        (action = 'registered' AND version = 1 AND from_state IS NULL AND to_state = 'draft') OR
        (action = 'draft_edited' AND from_state = 'draft' AND to_state = 'draft') OR
        (action = 'activated' AND from_state IN ('draft', 'inactive') AND to_state = 'active') OR
        (action = 'deactivated' AND from_state = 'active' AND to_state = 'inactive') OR
        (action = 'archived' AND from_state IN ('draft', 'active', 'inactive') AND to_state = 'archived')
    )
);

DROP TRIGGER communication_provider_configuration_guard ON communication_provider_configurations;
ALTER FUNCTION cbms_communication_provider_configuration_guard()
    RENAME TO cbms_communication_provider_configuration_guard_draft_only;

CREATE FUNCTION cbms_communication_provider_configuration_lifecycle_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE definition_row communication_provider_configurations%ROWTYPE;
DECLARE connection_row communication_provider_configurations%ROWTYPE;
DECLARE sender_row communication_provider_configurations%ROWTYPE;
DECLARE registration_row communication_provider_configurations%ROWTYPE;
DECLARE contract_row communication_channel_contract_versions%ROWTYPE;
DECLARE expected_action text;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Provider configuration identity is preserved'; END IF;
    IF NOT cbms_authorization_owner_exists(NEW.owner_kind, NEW.owner_id) OR
       NOT cbms_authorization_owner_exists(NEW.context_kind, NEW.context_id) THEN
        RAISE EXCEPTION 'Provider configuration owner or context is unavailable';
    END IF;

    IF NEW.configuration_type = 'provider_connection' THEN
        SELECT * INTO definition_row FROM communication_provider_configurations WHERE id = NEW.provider_definition_id;
        IF definition_row.configuration_type IS DISTINCT FROM 'provider_definition' THEN
            RAISE EXCEPTION 'Provider connection requires a registered Provider Definition';
        END IF;
    END IF;
    IF NEW.configuration_type IN ('sender_identity', 'external_registration', 'route') THEN
        SELECT * INTO connection_row FROM communication_provider_configurations WHERE id = NEW.connection_id;
        IF connection_row.configuration_type IS DISTINCT FROM 'provider_connection' OR
           (connection_row.context_kind, connection_row.context_id) IS DISTINCT FROM (NEW.context_kind, NEW.context_id) THEN
            RAISE EXCEPTION 'Provider configuration requires an exact contextual Connection';
        END IF;
    END IF;
    IF NEW.configuration_type IN ('route', 'external_registration') AND NEW.sender_identity_id IS NOT NULL THEN
        SELECT * INTO sender_row FROM communication_provider_configurations WHERE id = NEW.sender_identity_id;
        IF sender_row.configuration_type IS DISTINCT FROM 'sender_identity' OR
           (sender_row.context_kind, sender_row.context_id, sender_row.connection_id, sender_row.channel, sender_row.purpose)
             IS DISTINCT FROM (NEW.context_kind, NEW.context_id, NEW.connection_id, NEW.channel, NEW.purpose) THEN
            RAISE EXCEPTION 'Provider configuration requires an exact contextual Sender Identity';
        END IF;
    END IF;
    IF NEW.configuration_type = 'route' AND NEW.external_registration_id IS NOT NULL THEN
        SELECT * INTO registration_row FROM communication_provider_configurations WHERE id = NEW.external_registration_id;
        IF registration_row.configuration_type IS DISTINCT FROM 'external_registration' OR
           (registration_row.context_kind, registration_row.context_id, registration_row.connection_id,
            registration_row.channel, registration_row.purpose)
             IS DISTINCT FROM (NEW.context_kind, NEW.context_id, NEW.connection_id, NEW.channel, NEW.purpose) THEN
            RAISE EXCEPTION 'Route requires an exact compatible External Registration';
        END IF;
    END IF;
    IF NEW.configuration_type = 'route' THEN
        SELECT * INTO contract_row FROM communication_channel_contract_versions WHERE id = NEW.channel_contract_version_id;
        IF contract_row.state NOT IN ('draft', 'published') OR contract_row.revision <> NEW.channel_contract_revision OR NOT EXISTS (
            SELECT 1 FROM communication_channel_catalogues catalogue
            JOIN communication_provider_configurations connection ON connection.id = NEW.connection_id
            JOIN communication_provider_configurations definition ON definition.id = connection.provider_definition_id
            JOIN communication_channel_contract_history contract_history
              ON contract_history.contract_version_id = contract_row.id
             AND contract_history.revision = NEW.channel_contract_revision
            WHERE catalogue.id = contract_row.catalogue_id AND catalogue.channel = NEW.channel
              AND catalogue.state <> 'archived'
              AND contract_row.contract->>'adapter_identity' = definition.details->>'identity'
              AND contract_row.contract->>'adapter_version' = definition.details->>'version'
              AND contract_row.contract->'capabilities' @> '["dispatch"]'::jsonb
        ) THEN RAISE EXCEPTION 'Provider Route requires an exact compatible channel contract'; END IF;
    END IF;

    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'draft' OR NEW.version <> 1 OR NOT EXISTS (
            SELECT 1 FROM communication_provider_configuration_history h
            WHERE h.configuration_id = NEW.id AND h.version = 1 AND h.action = 'registered'
              AND h.from_state IS NULL AND h.to_state = 'draft'
              AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
              AND h.snapshot = jsonb_build_object(
                  'id', NEW.id, 'configuration_type', NEW.configuration_type,
                  'owner_kind', NEW.owner_kind, 'owner_id', NEW.owner_id,
                  'context_kind', NEW.context_kind, 'context_id', NEW.context_id,
                  'semantic_key', NEW.semantic_key, 'channel', NEW.channel, 'purpose', NEW.purpose,
                  'provider_definition_id', NEW.provider_definition_id, 'connection_id', NEW.connection_id,
                  'sender_identity_id', NEW.sender_identity_id,
                  'external_registration_id', NEW.external_registration_id,
                  'channel_contract_version_id', NEW.channel_contract_version_id,
                  'channel_contract_revision', NEW.channel_contract_revision,
                  'state', NEW.state, 'version', NEW.version, 'details', NEW.details
              )
        ) THEN RAISE EXCEPTION 'Provider configuration begins in non-serving Draft'; END IF;
        RETURN NEW;
    END IF;

    IF (NEW.id, NEW.configuration_type, NEW.owner_kind, NEW.owner_id, NEW.context_kind, NEW.context_id,
        NEW.semantic_key, NEW.channel, NEW.purpose, NEW.provider_definition_id, NEW.connection_id,
        NEW.sender_identity_id, NEW.external_registration_id, NEW.channel_contract_version_id,
        NEW.channel_contract_revision, NEW.created_at)
        IS DISTINCT FROM
       (OLD.id, OLD.configuration_type, OLD.owner_kind, OLD.owner_id, OLD.context_kind, OLD.context_id,
        OLD.semantic_key, OLD.channel, OLD.purpose, OLD.provider_definition_id, OLD.connection_id,
        OLD.sender_identity_id, OLD.external_registration_id, OLD.channel_contract_version_id,
        OLD.channel_contract_revision, OLD.created_at) OR NEW.version <> OLD.version + 1 THEN
        RAISE EXCEPTION 'Provider configuration identity or version is invalid';
    END IF;

    IF NEW.state = OLD.state THEN
        IF OLD.state <> 'draft' THEN RAISE EXCEPTION 'Only Draft provider configuration is editable'; END IF;
        expected_action := 'draft_edited';
    ELSE
        expected_action := CASE
            WHEN OLD.state = 'draft' AND NEW.state = 'active' THEN 'activated'
            WHEN OLD.state = 'inactive' AND NEW.state = 'active' THEN 'activated'
            WHEN OLD.state = 'active' AND NEW.state = 'inactive' THEN 'deactivated'
            WHEN OLD.state IN ('draft', 'active', 'inactive') AND NEW.state = 'archived' THEN 'archived'
            ELSE NULL
        END;
        IF expected_action IS NULL THEN RAISE EXCEPTION 'Provider configuration lifecycle transition is forbidden'; END IF;
        IF NEW.details IS DISTINCT FROM OLD.details THEN
            RAISE EXCEPTION 'Provider configuration lifecycle cannot edit configuration details';
        END IF;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM communication_provider_configuration_history h
        WHERE h.configuration_id = OLD.id AND h.version = NEW.version AND h.action = expected_action
          AND h.from_state IS NOT DISTINCT FROM OLD.state AND h.to_state = NEW.state
          AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
          AND h.snapshot = jsonb_build_object(
              'id', NEW.id, 'configuration_type', NEW.configuration_type,
              'owner_kind', NEW.owner_kind, 'owner_id', NEW.owner_id,
              'context_kind', NEW.context_kind, 'context_id', NEW.context_id,
              'semantic_key', NEW.semantic_key, 'channel', NEW.channel, 'purpose', NEW.purpose,
              'provider_definition_id', NEW.provider_definition_id, 'connection_id', NEW.connection_id,
              'sender_identity_id', NEW.sender_identity_id,
              'external_registration_id', NEW.external_registration_id,
              'channel_contract_version_id', NEW.channel_contract_version_id,
              'channel_contract_revision', NEW.channel_contract_revision,
              'state', NEW.state, 'version', NEW.version, 'details', NEW.details
          )
    ) THEN RAISE EXCEPTION 'Provider configuration transition is missing exact immutable history'; END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER communication_provider_configuration_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_provider_configurations FOR EACH ROW EXECUTE FUNCTION cbms_communication_provider_configuration_lifecycle_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_provider_configurations WHERE state <> 'draft') OR
       EXISTS (SELECT 1 FROM communication_provider_configuration_history WHERE action NOT IN ('registered', 'draft_edited')) THEN
        RAISE EXCEPTION 'Provider configuration lifecycle history prevents rollback';
    END IF;
END $$;

DROP TRIGGER communication_provider_configuration_guard ON communication_provider_configurations;
DROP FUNCTION cbms_communication_provider_configuration_lifecycle_guard();
ALTER TABLE communication_provider_configurations DROP CONSTRAINT communication_provider_config_shape;
ALTER TABLE communication_provider_configuration_history DROP CONSTRAINT communication_provider_history_shape;
ALTER TABLE communication_provider_configurations ADD CONSTRAINT communication_provider_config_shape CHECK (
    configuration_type IN ('provider_definition', 'provider_connection', 'sender_identity', 'external_registration', 'route') AND
    owner_kind IN ('main', 'provider', 'organization', 'distributor', 'shop') AND
    context_kind IN ('main', 'provider', 'organization', 'distributor', 'shop') AND
    state = 'draft' AND version > 0 AND semantic_key ~ '^[a-z][a-z0-9_.:@-]{0,149}$' AND
    (purpose IS NULL OR purpose ~ '^[a-z][a-z0-9_.-]{0,99}$') AND
    (channel IS NULL OR channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push')) AND
    jsonb_typeof(details) = 'object' AND NOT cbms_communication_contains_protected_key(details) AND
    NOT cbms_communication_contains_external_uri(details) AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
    AND (
        (configuration_type = 'provider_definition' AND owner_kind = 'main' AND context_kind = 'main' AND owner_id = context_id
            AND channel IS NULL AND purpose IS NULL AND provider_definition_id IS NULL AND connection_id IS NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL
            AND details ?& ARRAY['identity', 'version', 'channel_capabilities']
            AND jsonb_typeof(details->'identity') = 'string' AND jsonb_typeof(details->'version') = 'number'
            AND jsonb_typeof(details->'channel_capabilities') = 'object'
            AND semantic_key = COALESCE(details->>'identity', '') || '@' || COALESCE(details->>'version', '')) OR
        (configuration_type = 'provider_connection' AND provider_definition_id IS NOT NULL AND connection_id IS NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL AND channel IS NULL AND purpose IS NULL
            AND details ? 'external_account_reference' AND (details - 'external_account_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'external_account_reference') = 'string'
            AND details->>'external_account_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'sender_identity' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL AND channel IS NOT NULL AND purpose IS NOT NULL
            AND details ? 'external_identity_reference' AND (details - 'external_identity_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'external_identity_reference') = 'string'
            AND details->>'external_identity_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'external_registration' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND external_registration_id IS NULL AND channel_contract_version_id IS NULL AND channel_contract_revision IS NULL
            AND channel IS NOT NULL AND purpose IS NOT NULL
            AND details ? 'registration_reference' AND (details - 'registration_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'registration_reference') = 'string'
            AND details->>'registration_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'route' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND sender_identity_id IS NOT NULL AND channel_contract_version_id IS NOT NULL AND channel_contract_revision IS NOT NULL
            AND channel IS NOT NULL AND purpose IS NOT NULL
            AND details ? 'priority' AND (details - 'priority') = '{}'::jsonb
            AND jsonb_typeof(details->'priority') = 'number'
            AND details->>'priority' ~ '^[1-9][0-9]*$')
    )
);
ALTER TABLE communication_provider_configuration_history ADD CONSTRAINT communication_provider_history_shape CHECK (
    version > 0 AND action IN ('registered', 'draft_edited') AND to_state = 'draft' AND
    (from_state IS NULL OR from_state = 'draft') AND jsonb_typeof(snapshot) = 'object' AND
    NOT cbms_communication_contains_protected_key(snapshot) AND
    NOT cbms_communication_contains_external_uri(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER FUNCTION cbms_communication_provider_configuration_guard_draft_only()
    RENAME TO cbms_communication_provider_configuration_guard;
CREATE TRIGGER communication_provider_configuration_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_provider_configurations FOR EACH ROW EXECUTE FUNCTION cbms_communication_provider_configuration_guard();
SQL);
    }
};
