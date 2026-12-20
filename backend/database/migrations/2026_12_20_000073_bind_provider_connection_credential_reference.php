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
            AND (
                (details ? 'external_account_reference' AND (details - 'external_account_reference') = '{}'::jsonb
                 AND jsonb_typeof(details->'external_account_reference') = 'string'
                 AND details->>'external_account_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') OR
                (details ?& ARRAY['external_account_reference', 'credential_reference', 'credential_generation']
                 AND (details - 'external_account_reference' - 'credential_reference' - 'credential_generation') = '{}'::jsonb
                 AND jsonb_typeof(details->'external_account_reference') = 'string'
                 AND details->>'external_account_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$'
                 AND jsonb_typeof(details->'credential_reference') = 'string'
                 AND details->>'credential_reference' ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$'
                 AND jsonb_typeof(details->'credential_generation') = 'number'
                 AND details->>'credential_generation' ~ '^[1-9][0-9]*$')
            )) OR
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_provider_configurations
        WHERE configuration_type = 'provider_connection' AND details ? 'credential_reference') THEN
        RAISE EXCEPTION 'Provider credential binding records prevent rollback';
    END IF;
END $$;

ALTER TABLE communication_provider_configurations DROP CONSTRAINT communication_provider_config_shape;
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
            AND channel_contract_revision IS NULL AND details ?& ARRAY['identity', 'version', 'channel_capabilities']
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
SQL);
    }
};
