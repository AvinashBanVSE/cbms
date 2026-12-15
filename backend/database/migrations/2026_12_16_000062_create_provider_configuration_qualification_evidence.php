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
        Schema::create('communication_provider_configuration_qualification_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('configuration_id');
            $table->unsignedBigInteger('configuration_version');
            $table->string('channel', 32);
            $table->string('external_environment', 100);
            $table->string('adapter_identity', 150);
            $table->unsignedInteger('adapter_version');
            $table->string('purpose', 100);
            $table->string('method', 100);
            $table->string('actual_result', 20);
            $table->timestampTz('checked_at', 6);
            $table->timestampTz('recheck_at', 6);
            $table->string('provider_rights_reference', 200)->nullable();
            $table->string('evidence_reference', 200);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('configuration_id')->references('id')->on('communication_provider_configurations')->restrictOnDelete();
            $table->index([
                'configuration_id', 'configuration_version', 'channel', 'purpose', 'external_environment', 'checked_at',
            ], 'provider_configuration_qualification_current');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_provider_configuration_qualification_evidence ADD CONSTRAINT provider_configuration_qualification_shape CHECK (
    configuration_version > 0 AND
    channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push') AND
    external_environment ~ '^[a-z][a-z0-9_.-]{0,99}$' AND
    adapter_identity ~ '^[a-z][a-z0-9_.-]{1,149}$' AND adapter_version > 0 AND
    purpose ~ '^[a-z][a-z0-9_.-]{0,99}$' AND
    method ~ '^[a-z][a-z0-9_.-]{1,99}$' AND
    actual_result IN ('qualified', 'not_qualified', 'indeterminate') AND
    (provider_rights_reference IS NULL OR provider_rights_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@/-]{0,199}$') AND
    (actual_result <> 'qualified' OR provider_rights_reference IS NOT NULL) AND
    evidence_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@/-]{0,199}$' AND
    checked_at < recheck_at AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_provider_configuration_qualification_evidence ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_provider_configuration_qualification_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Provider configuration qualification evidence is append only'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM communication_provider_configurations configuration
        WHERE configuration.id = NEW.configuration_id AND configuration.version = NEW.configuration_version
          AND configuration.configuration_type IN ('provider_connection', 'sender_identity', 'external_registration', 'route')
          AND (configuration.channel IS NULL OR configuration.channel = NEW.channel)
          AND (configuration.purpose IS NULL OR configuration.purpose = NEW.purpose)
    ) THEN RAISE EXCEPTION 'Provider qualification must bind the current exact configuration version'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER provider_configuration_qualification_immutable
    BEFORE INSERT OR UPDATE OR DELETE ON communication_provider_configuration_qualification_evidence
    FOR EACH ROW EXECUTE FUNCTION cbms_provider_configuration_qualification_guard();
CREATE TRIGGER provider_configuration_qualification_no_truncate
    BEFORE TRUNCATE ON communication_provider_configuration_qualification_evidence
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_provider_configuration_qualification_guard();

CREATE FUNCTION cbms_provider_configuration_activation_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE adapter_definition communication_provider_configurations%ROWTYPE;
DECLARE provider_connection communication_provider_configurations%ROWTYPE;
DECLARE sender_identity communication_provider_configurations%ROWTYPE;
DECLARE external_registration communication_provider_configurations%ROWTYPE;
DECLARE channel_contract communication_channel_contract_versions%ROWTYPE;
DECLARE effective_selection communication_channel_effective_contracts%ROWTYPE;
DECLARE latest_checked_at timestamptz;
DECLARE latest_qualified_count integer;
BEGIN
    IF TG_OP <> 'UPDATE' OR NEW.state <> 'active' OR OLD.state = 'active' THEN RETURN NEW; END IF;
    IF NEW.configuration_type = 'provider_definition' THEN
        RETURN NEW;
    END IF;

    IF NEW.configuration_type = 'provider_connection' THEN
        SELECT * INTO adapter_definition FROM communication_provider_configurations
        WHERE id = NEW.provider_definition_id AND configuration_type = 'provider_definition' AND state = 'active';
    ELSE
        SELECT * INTO provider_connection FROM communication_provider_configurations
        WHERE id = NEW.connection_id AND configuration_type = 'provider_connection' AND state = 'active';
        IF NOT FOUND THEN RAISE EXCEPTION 'Provider configuration dependency is not Active'; END IF;
        SELECT definition.* INTO adapter_definition
        FROM communication_provider_configurations definition
        WHERE definition.id = provider_connection.provider_definition_id
          AND definition.configuration_type = 'provider_definition' AND definition.state = 'active';
    END IF;
    IF adapter_definition.id IS NULL THEN RAISE EXCEPTION 'Registered Provider Definition is not Active'; END IF;

    IF NEW.configuration_type = 'sender_identity' THEN
        SELECT * INTO sender_identity FROM communication_provider_configurations
        WHERE id = NEW.connection_id AND configuration_type = 'provider_connection' AND state = 'active';
    ELSIF NEW.configuration_type = 'external_registration' AND NEW.sender_identity_id IS NOT NULL THEN
        SELECT * INTO sender_identity FROM communication_provider_configurations
        WHERE id = NEW.sender_identity_id AND configuration_type = 'sender_identity' AND state = 'active';
        IF sender_identity.id IS NULL THEN RAISE EXCEPTION 'Provider registration sender dependency is not Active'; END IF;
    ELSIF NEW.configuration_type = 'route' THEN
        SELECT * INTO sender_identity FROM communication_provider_configurations
        WHERE id = NEW.sender_identity_id AND configuration_type = 'sender_identity' AND state = 'active';
        IF NEW.external_registration_id IS NOT NULL THEN
            SELECT * INTO external_registration FROM communication_provider_configurations
            WHERE id = NEW.external_registration_id AND configuration_type = 'external_registration' AND state = 'active';
        END IF;
        SELECT * INTO channel_contract FROM communication_channel_contract_versions
        WHERE id = NEW.channel_contract_version_id AND revision = NEW.channel_contract_revision AND state = 'published';
        IF channel_contract.id IS NULL THEN RAISE EXCEPTION 'Provider Route contract is not current and Published'; END IF;
        SELECT selection.* INTO effective_selection
        FROM communication_channel_effective_contracts selection
        JOIN communication_channel_catalogues catalogue ON catalogue.id = selection.catalogue_id
        WHERE selection.catalogue_id = channel_contract.catalogue_id
          AND selection.contract_version_id = channel_contract.id
          AND selection.contract_revision = channel_contract.revision
          AND catalogue.channel = NEW.channel AND catalogue.state = 'active';
        IF effective_selection.catalogue_id IS NULL THEN RAISE EXCEPTION 'Provider Route channel selection is not Active'; END IF;
        IF sender_identity.id IS NULL OR (NEW.external_registration_id IS NOT NULL AND external_registration.id IS NULL) THEN
            RAISE EXCEPTION 'Provider Route sender or registration dependency is not Active';
        END IF;
        IF NEW.external_registration_id IS NULL AND NOT EXISTS (
            SELECT 1 FROM jsonb_array_elements(COALESCE(
                adapter_definition.details->'external_registration_not_applicable_for', '[]'::jsonb
            )) AS applicability(value)
            WHERE applicability.value->>'channel' = NEW.channel
              AND applicability.value->>'purpose' = NEW.purpose
        ) THEN RAISE EXCEPTION 'Provider Route requires an External Registration or exact registered non-applicability'; END IF;
    END IF;

    SELECT max(e.checked_at) INTO latest_checked_at
    FROM communication_provider_configuration_qualification_evidence e
    WHERE e.configuration_id = NEW.id AND e.configuration_version = OLD.version
      AND e.channel = COALESCE(NEW.channel, e.channel) AND e.purpose = COALESCE(NEW.purpose, e.purpose)
      AND e.adapter_identity = adapter_definition.details->>'identity'
      AND e.adapter_version = (adapter_definition.details->>'version')::integer;
    IF latest_checked_at IS NULL THEN RAISE EXCEPTION 'Current provider qualification evidence is required'; END IF;
    SELECT count(*) INTO latest_qualified_count
    FROM communication_provider_configuration_qualification_evidence e
    WHERE e.configuration_id = NEW.id AND e.configuration_version = OLD.version
      AND e.channel = COALESCE(NEW.channel, e.channel) AND e.purpose = COALESCE(NEW.purpose, e.purpose)
      AND e.adapter_identity = adapter_definition.details->>'identity'
      AND e.adapter_version = (adapter_definition.details->>'version')::integer
      AND e.checked_at = latest_checked_at AND e.actual_result = 'qualified'
      AND e.provider_rights_reference IS NOT NULL AND e.recheck_at > now();
    IF latest_qualified_count <> 1 THEN RAISE EXCEPTION 'Latest provider qualification does not prove current external rights'; END IF;

    IF NEW.configuration_type = 'route' THEN
        IF NOT EXISTS (
            SELECT 1 FROM communication_channel_qualification_evidence q
            WHERE q.catalogue_id = channel_contract.catalogue_id
              AND q.contract_version_id = channel_contract.id AND q.contract_revision = channel_contract.revision
              AND q.selection_generation = effective_selection.generation AND q.channel = NEW.channel
              AND q.external_environment = (
                  SELECT e.external_environment FROM communication_provider_configuration_qualification_evidence e
                  WHERE e.configuration_id = NEW.id AND e.configuration_version = OLD.version
                    AND e.checked_at = latest_checked_at
              ) AND q.purpose = NEW.purpose AND q.actual_result = 'qualified' AND q.recheck_at > now()
              AND q.adapter_identity = channel_contract.contract->>'adapter_identity'
              AND q.adapter_version = (channel_contract.contract->>'adapter_version')::integer
              AND q.checked_at = (
                  SELECT max(latest.checked_at) FROM communication_channel_qualification_evidence latest
                  WHERE latest.catalogue_id = q.catalogue_id AND latest.contract_version_id = q.contract_version_id
                    AND latest.contract_revision = q.contract_revision AND latest.selection_generation = q.selection_generation
                    AND latest.channel = q.channel AND latest.external_environment = q.external_environment
                    AND latest.adapter_identity = q.adapter_identity AND latest.adapter_version = q.adapter_version
                    AND latest.purpose = q.purpose
              ) AND 1 = (
                  SELECT count(*) FROM communication_channel_qualification_evidence unique_latest
                  WHERE unique_latest.catalogue_id = q.catalogue_id AND unique_latest.contract_version_id = q.contract_version_id
                    AND unique_latest.contract_revision = q.contract_revision AND unique_latest.selection_generation = q.selection_generation
                    AND unique_latest.channel = q.channel AND unique_latest.external_environment = q.external_environment
                    AND unique_latest.adapter_identity = q.adapter_identity AND unique_latest.adapter_version = q.adapter_version
                    AND unique_latest.purpose = q.purpose AND unique_latest.checked_at = q.checked_at
              )
        ) THEN RAISE EXCEPTION 'Provider Route channel qualification is not current'; END IF;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER provider_configuration_activation_qualification
    BEFORE UPDATE OF state ON communication_provider_configurations
    FOR EACH ROW EXECUTE FUNCTION cbms_provider_configuration_activation_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_provider_configuration_qualification_evidence) THEN
        RAISE EXCEPTION 'Provider configuration qualification evidence prevents rollback';
    END IF;
END $$;
DROP TRIGGER IF EXISTS provider_configuration_qualification_no_truncate ON communication_provider_configuration_qualification_evidence;
DROP TRIGGER IF EXISTS provider_configuration_qualification_immutable ON communication_provider_configuration_qualification_evidence;
DROP FUNCTION IF EXISTS cbms_provider_configuration_qualification_guard();
DROP TRIGGER IF EXISTS provider_configuration_activation_qualification ON communication_provider_configurations;
DROP FUNCTION IF EXISTS cbms_provider_configuration_activation_guard();
SQL);
        Schema::dropIfExists('communication_provider_configuration_qualification_evidence');
    }
};
