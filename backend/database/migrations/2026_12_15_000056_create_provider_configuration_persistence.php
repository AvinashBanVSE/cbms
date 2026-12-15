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
        Schema::create('communication_provider_configurations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('configuration_type', 30);
            $table->string('owner_kind', 20);
            $table->uuid('owner_id');
            $table->string('context_kind', 20);
            $table->uuid('context_id');
            $table->string('semantic_key', 150);
            $table->string('channel', 32)->nullable();
            $table->string('purpose', 100)->nullable();
            $table->uuid('provider_definition_id')->nullable();
            $table->uuid('connection_id')->nullable();
            $table->uuid('sender_identity_id')->nullable();
            $table->uuid('external_registration_id')->nullable();
            $table->uuid('channel_contract_version_id')->nullable();
            $table->unsignedBigInteger('channel_contract_revision')->nullable();
            $table->string('state', 10)->default('draft');
            $table->unsignedBigInteger('version')->default(1);
            $table->jsonb('details');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique([
                'configuration_type', 'owner_kind', 'owner_id', 'context_kind', 'context_id', 'semantic_key',
            ], 'communication_provider_config_identity');
            $table->foreign(['channel_contract_version_id', 'channel_contract_revision'], 'communication_provider_contract_revision_fk')
                ->references(['contract_version_id', 'revision'])->on('communication_channel_contract_history')->restrictOnDelete();
            $table->index(['context_kind', 'context_id', 'configuration_type', 'state'], 'communication_provider_context_state');
        });

        Schema::table('communication_provider_configurations', function (Blueprint $table): void {
            $table->foreign('provider_definition_id')->references('id')->on('communication_provider_configurations')->restrictOnDelete();
            $table->foreign('connection_id')->references('id')->on('communication_provider_configurations')->restrictOnDelete();
            $table->foreign('sender_identity_id')->references('id')->on('communication_provider_configurations')->restrictOnDelete();
            $table->foreign('external_registration_id')->references('id')->on('communication_provider_configurations')->restrictOnDelete();
        });

        Schema::create('communication_provider_configuration_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('configuration_id');
            $table->unsignedBigInteger('version');
            $table->string('action', 20);
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('configuration_id', 'communication_provider_history_config_fk')
                ->references('id')->on('communication_provider_configurations')->restrictOnDelete();
            $table->unique(['configuration_id', 'version'], 'communication_provider_history_version');
        });

        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_communication_contains_external_uri(document jsonb) RETURNS boolean
LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$
    SELECT CASE jsonb_typeof(document)
        WHEN 'object' THEN EXISTS (
            SELECT 1 FROM jsonb_each(document) AS entry(key, nested_value)
            WHERE cbms_communication_contains_external_uri(entry.nested_value)
        )
        WHEN 'array' THEN EXISTS (
            SELECT 1 FROM jsonb_array_elements(document) AS item(nested_value)
            WHERE cbms_communication_contains_external_uri(item.nested_value)
        )
        WHEN 'string' THEN document #>> '{}' ~* '[a-z][a-z0-9+.-]*://'
        ELSE FALSE
    END
$$;
ALTER TABLE communication_provider_configuration_history
    ALTER CONSTRAINT communication_provider_history_config_fk DEFERRABLE INITIALLY DEFERRED;

ALTER TABLE communication_provider_configurations ADD CONSTRAINT communication_provider_config_shape CHECK (
    configuration_type IN ('provider_definition', 'provider_connection', 'sender_identity', 'external_registration', 'route') AND
    owner_kind IN ('main', 'provider', 'organization', 'distributor', 'shop') AND
    context_kind IN ('main', 'provider', 'organization', 'distributor', 'shop') AND
    state = 'draft' AND version > 0 AND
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
            AND channel_contract_revision IS NULL
            AND channel IS NULL AND purpose IS NULL
            AND details ? 'external_account_reference' AND (details - 'external_account_reference') = '{}'::jsonb
            AND jsonb_typeof(details->'external_account_reference') = 'string'
            AND details->>'external_account_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
        (configuration_type = 'sender_identity' AND provider_definition_id IS NULL AND connection_id IS NOT NULL
            AND sender_identity_id IS NULL AND external_registration_id IS NULL AND channel_contract_version_id IS NULL
            AND channel_contract_revision IS NULL
            AND channel IS NOT NULL AND purpose IS NOT NULL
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

ALTER TABLE communication_provider_configurations ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_provider_configuration_history ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_communication_provider_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Provider configuration history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_provider_history_immutable BEFORE UPDATE OR DELETE
    ON communication_provider_configuration_history FOR EACH ROW EXECUTE FUNCTION cbms_communication_provider_history_guard();
CREATE TRIGGER communication_provider_history_no_truncate BEFORE TRUNCATE
    ON communication_provider_configuration_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_provider_history_guard();

CREATE FUNCTION cbms_communication_provider_configuration_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE definition_row communication_provider_configurations%ROWTYPE;
DECLARE connection_row communication_provider_configurations%ROWTYPE;
DECLARE sender_row communication_provider_configurations%ROWTYPE;
DECLARE registration_row communication_provider_configurations%ROWTYPE;
DECLARE contract_row communication_channel_contract_versions%ROWTYPE;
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
        ) THEN
            RAISE EXCEPTION 'Provider configuration begins in non-serving Draft';
        END IF;
        RETURN NEW;
    END IF;

    IF (NEW.id, NEW.configuration_type, NEW.owner_kind, NEW.owner_id, NEW.context_kind, NEW.context_id,
        NEW.semantic_key, NEW.channel, NEW.purpose, NEW.provider_definition_id, NEW.connection_id,
        NEW.sender_identity_id, NEW.external_registration_id, NEW.channel_contract_version_id,
        NEW.channel_contract_revision, NEW.state, NEW.created_at)
        IS DISTINCT FROM
       (OLD.id, OLD.configuration_type, OLD.owner_kind, OLD.owner_id, OLD.context_kind, OLD.context_id,
        OLD.semantic_key, OLD.channel, OLD.purpose, OLD.provider_definition_id, OLD.connection_id,
        OLD.sender_identity_id, OLD.external_registration_id, OLD.channel_contract_version_id,
        OLD.channel_contract_revision, OLD.state, OLD.created_at) OR
       OLD.state <> 'draft' OR NEW.version <> OLD.version + 1 OR NOT EXISTS (
            SELECT 1 FROM communication_provider_configuration_history h
            WHERE h.configuration_id = OLD.id AND h.version = NEW.version AND h.action = 'draft_edited'
              AND h.from_state = 'draft' AND h.to_state = 'draft'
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
       ) THEN RAISE EXCEPTION 'Invalid provider configuration Draft edit or missing history'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_provider_configuration_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_provider_configurations FOR EACH ROW EXECUTE FUNCTION cbms_communication_provider_configuration_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_provider_configuration_guard ON communication_provider_configurations;
DROP FUNCTION IF EXISTS cbms_communication_provider_configuration_guard();
DROP TRIGGER IF EXISTS communication_provider_history_no_truncate ON communication_provider_configuration_history;
DROP TRIGGER IF EXISTS communication_provider_history_immutable ON communication_provider_configuration_history;
DROP FUNCTION IF EXISTS cbms_communication_provider_history_guard();
SQL);
        Schema::dropIfExists('communication_provider_configuration_history');
        Schema::dropIfExists('communication_provider_configurations');
        DB::unprepared('DROP FUNCTION IF EXISTS cbms_communication_contains_external_uri(jsonb)');
    }
};
