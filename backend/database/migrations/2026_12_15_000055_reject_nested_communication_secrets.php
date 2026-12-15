<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_communication_contains_protected_key(document jsonb) RETURNS boolean
LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$
    SELECT CASE jsonb_typeof(document)
        WHEN 'object' THEN EXISTS (
            SELECT 1 FROM jsonb_each(document) AS entry(key, nested_value)
            WHERE lower(entry.key) = ANY (ARRAY[
                'access_key', 'api_key', 'authorization', 'bearer', 'client_secret', 'credential',
                'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook'
            ]::text[])
            OR cbms_communication_contains_protected_key(entry.nested_value)
        )
        WHEN 'array' THEN EXISTS (
            SELECT 1 FROM jsonb_array_elements(document) AS item(nested_value)
            WHERE cbms_communication_contains_protected_key(item.nested_value)
        )
        ELSE FALSE
    END
$$;

ALTER TABLE communication_channel_catalogues DROP CONSTRAINT communication_catalogue_shape;
ALTER TABLE communication_channel_catalogues ADD CONSTRAINT communication_catalogue_shape CHECK (
    channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push') AND
    state IN ('draft', 'active', 'inactive', 'archived') AND version > 0 AND
    jsonb_typeof(metadata) = 'object' AND NOT cbms_communication_contains_protected_key(metadata) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_catalogue_history DROP CONSTRAINT communication_catalogue_history_shape;
ALTER TABLE communication_channel_catalogue_history ADD CONSTRAINT communication_catalogue_history_shape CHECK (
    action IN ('registered', 'metadata_edit') AND version > 0 AND
    to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_contract_versions DROP CONSTRAINT communication_contract_version_shape;
ALTER TABLE communication_channel_contract_versions ADD CONSTRAINT communication_contract_version_shape CHECK (
    state IN ('draft', 'published', 'discarded') AND version > 0 AND revision > 0 AND
    jsonb_typeof(contract) = 'object' AND NOT cbms_communication_contains_protected_key(contract) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_contract_history DROP CONSTRAINT communication_contract_history_shape;
ALTER TABLE communication_channel_contract_history ADD CONSTRAINT communication_contract_history_shape CHECK (
    action IN ('created', 'modified', 'discarded') AND revision > 0 AND
    to_state IN ('draft', 'published', 'discarded') AND
    (from_state IS NULL OR from_state IN ('draft', 'published', 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND NOT cbms_communication_contains_protected_key(snapshot) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_channel_catalogues DROP CONSTRAINT communication_catalogue_shape;
ALTER TABLE communication_channel_catalogues ADD CONSTRAINT communication_catalogue_shape CHECK (
    channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push') AND
    state IN ('draft', 'active', 'inactive', 'archived') AND version > 0 AND
    jsonb_typeof(metadata) = 'object' AND
    NOT (metadata ?| ARRAY['endpoint', 'secret', 'credential', 'token', 'password', 'webhook']) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_catalogue_history DROP CONSTRAINT communication_catalogue_history_shape;
ALTER TABLE communication_channel_catalogue_history ADD CONSTRAINT communication_catalogue_history_shape CHECK (
    action IN ('registered', 'metadata_edit') AND version > 0 AND
    to_state IN ('draft', 'active', 'inactive', 'archived') AND
    (from_state IS NULL OR from_state IN ('draft', 'active', 'inactive', 'archived')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_contract_versions DROP CONSTRAINT communication_contract_version_shape;
ALTER TABLE communication_channel_contract_versions ADD CONSTRAINT communication_contract_version_shape CHECK (
    state IN ('draft', 'published', 'discarded') AND version > 0 AND revision > 0 AND
    jsonb_typeof(contract) = 'object' AND
    NOT (contract ?| ARRAY['endpoint', 'secret', 'credential', 'token', 'password', 'webhook']) AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

ALTER TABLE communication_channel_contract_history DROP CONSTRAINT communication_contract_history_shape;
ALTER TABLE communication_channel_contract_history ADD CONSTRAINT communication_contract_history_shape CHECK (
    action IN ('created', 'modified', 'discarded') AND revision > 0 AND
    to_state IN ('draft', 'published', 'discarded') AND
    (from_state IS NULL OR from_state IN ('draft', 'published', 'discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0
);

DROP FUNCTION cbms_communication_contains_protected_key(jsonb);
SQL);
    }
};
