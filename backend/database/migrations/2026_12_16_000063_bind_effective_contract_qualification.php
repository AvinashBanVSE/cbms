<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_channel_qualification_evidence
    ADD CONSTRAINT communication_qualification_selection_binding UNIQUE (
        id, catalogue_id, contract_version_id, contract_revision, selection_generation, external_environment, purpose
    );

ALTER TABLE communication_channel_effective_contracts
    ADD COLUMN qualification_evidence_id uuid NULL,
    ADD COLUMN qualification_environment varchar(100) NULL,
    ADD COLUMN qualification_purpose varchar(100) NULL;
ALTER TABLE communication_channel_effective_contracts
    ADD CONSTRAINT communication_effective_qualification_exact FOREIGN KEY (
        qualification_evidence_id, catalogue_id, contract_version_id, contract_revision,
        generation, qualification_environment, qualification_purpose
    ) REFERENCES communication_channel_qualification_evidence (
        id, catalogue_id, contract_version_id, contract_revision, selection_generation, external_environment, purpose
    ) NOT VALID,
    ADD CONSTRAINT communication_effective_qualification_required CHECK (
        qualification_evidence_id IS NOT NULL AND qualification_environment IS NOT NULL AND
        qualification_environment ~ '^[a-z][a-z0-9_.-]{0,99}$' AND qualification_purpose IS NOT NULL AND
        qualification_purpose ~ '^[a-z][a-z0-9_.-]{0,99}$'
    ) NOT VALID;

ALTER TABLE communication_channel_effective_contract_history
    ADD COLUMN qualification_evidence_id uuid NULL,
    ADD COLUMN qualification_environment varchar(100) NULL,
    ADD COLUMN qualification_purpose varchar(100) NULL;
ALTER TABLE communication_channel_effective_contract_history
    ADD CONSTRAINT communication_effective_history_qualification_exact FOREIGN KEY (
        qualification_evidence_id, catalogue_id, contract_version_id, contract_revision,
        generation, qualification_environment, qualification_purpose
    ) REFERENCES communication_channel_qualification_evidence (
        id, catalogue_id, contract_version_id, contract_revision, selection_generation, external_environment, purpose
    ) NOT VALID,
    ADD CONSTRAINT communication_effective_history_qualification_required CHECK (
        qualification_evidence_id IS NOT NULL AND qualification_environment IS NOT NULL AND
        qualification_environment ~ '^[a-z][a-z0-9_.-]{0,99}$' AND qualification_purpose IS NOT NULL AND
        qualification_purpose ~ '^[a-z][a-z0-9_.-]{0,99}$'
    ) NOT VALID;

CREATE FUNCTION cbms_communication_effective_qualification_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE evidence communication_channel_qualification_evidence%ROWTYPE;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Effective communication qualification binding is preserved'; END IF;
    SELECT * INTO evidence FROM communication_channel_qualification_evidence
    WHERE id = NEW.qualification_evidence_id AND catalogue_id = NEW.catalogue_id
      AND contract_version_id = NEW.contract_version_id AND contract_revision = NEW.contract_revision
      AND selection_generation = NEW.generation AND external_environment = NEW.qualification_environment
      AND purpose = NEW.qualification_purpose;
    IF evidence.id IS NULL OR evidence.actual_result <> 'qualified'
       OR evidence.checked_at > now() OR evidence.recheck_at <= now()
       OR evidence.channel IS DISTINCT FROM (SELECT channel FROM communication_channel_catalogues WHERE id = NEW.catalogue_id)
       OR evidence.checked_at IS DISTINCT FROM (
           SELECT max(latest.checked_at) FROM communication_channel_qualification_evidence latest
           WHERE latest.catalogue_id = NEW.catalogue_id
             AND latest.contract_version_id = NEW.contract_version_id
             AND latest.contract_revision = NEW.contract_revision
             AND latest.selection_generation = NEW.generation
             AND latest.external_environment = NEW.qualification_environment
             AND latest.purpose = NEW.qualification_purpose
             AND latest.adapter_identity = evidence.adapter_identity
             AND latest.adapter_version = evidence.adapter_version
             AND latest.channel = evidence.channel
       ) OR 1 <> (
           SELECT count(*) FROM communication_channel_qualification_evidence latest
           WHERE latest.catalogue_id = NEW.catalogue_id
             AND latest.contract_version_id = NEW.contract_version_id
             AND latest.contract_revision = NEW.contract_revision
             AND latest.selection_generation = NEW.generation
             AND latest.external_environment = NEW.qualification_environment
             AND latest.purpose = NEW.qualification_purpose
             AND latest.adapter_identity = evidence.adapter_identity
             AND latest.adapter_version = evidence.adapter_version
             AND latest.channel = evidence.channel
             AND latest.checked_at = evidence.checked_at
       ) THEN
        RAISE EXCEPTION 'Effective communication selection requires current qualified evidence';
    END IF;
    IF TG_OP = 'UPDATE' AND (
        NEW.qualification_evidence_id IS NOT DISTINCT FROM OLD.qualification_evidence_id AND
        NEW.qualification_environment IS NOT DISTINCT FROM OLD.qualification_environment AND
        NEW.qualification_purpose IS NOT DISTINCT FROM OLD.qualification_purpose
    ) AND NEW.generation = OLD.generation THEN
        RAISE EXCEPTION 'Effective communication qualification requires a new selection generation';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER communication_effective_qualification_guard
    BEFORE INSERT OR UPDATE OR DELETE ON communication_channel_effective_contracts
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_effective_qualification_guard();

CREATE OR REPLACE FUNCTION cbms_communication_effective_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE latest_checked_at timestamptz;
DECLARE latest_count integer;
DECLARE expected_adapter_identity text;
DECLARE expected_adapter_version integer;
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Communication effective contract history is append only'; END IF;
    SELECT contract.contract->>'adapter_identity', (contract.contract->>'adapter_version')::integer
    INTO expected_adapter_identity, expected_adapter_version
    FROM communication_channel_contract_versions contract
    WHERE contract.id = NEW.contract_version_id AND contract.catalogue_id = NEW.catalogue_id
      AND contract.revision = NEW.contract_revision AND contract.state = 'published';
    IF expected_adapter_identity IS NULL OR expected_adapter_version IS NULL THEN
        RAISE EXCEPTION 'Effective communication history requires a current Published contract';
    END IF;
    SELECT max(checked_at) INTO latest_checked_at
    FROM communication_channel_qualification_evidence
    WHERE catalogue_id = NEW.catalogue_id AND contract_version_id = NEW.contract_version_id
      AND contract_revision = NEW.contract_revision AND selection_generation = NEW.generation
      AND external_environment = NEW.qualification_environment AND purpose = NEW.qualification_purpose
      AND channel = (SELECT channel FROM communication_channel_catalogues WHERE id = NEW.catalogue_id)
      AND adapter_identity = expected_adapter_identity AND adapter_version = expected_adapter_version;
    SELECT count(*) INTO latest_count
    FROM communication_channel_qualification_evidence
    WHERE catalogue_id = NEW.catalogue_id AND contract_version_id = NEW.contract_version_id
      AND contract_revision = NEW.contract_revision AND selection_generation = NEW.generation
      AND external_environment = NEW.qualification_environment AND purpose = NEW.qualification_purpose
      AND channel = (SELECT channel FROM communication_channel_catalogues WHERE id = NEW.catalogue_id)
      AND adapter_identity = expected_adapter_identity AND adapter_version = expected_adapter_version
      AND checked_at = latest_checked_at;
    IF latest_checked_at IS NULL OR latest_count <> 1 OR NOT EXISTS (
        SELECT 1 FROM communication_channel_qualification_evidence evidence
        JOIN communication_channel_catalogues catalogue
          ON catalogue.id = evidence.catalogue_id
        JOIN communication_channel_contract_versions contract
          ON contract.id = evidence.contract_version_id AND contract.catalogue_id = evidence.catalogue_id
        WHERE evidence.id = NEW.qualification_evidence_id AND evidence.catalogue_id = NEW.catalogue_id
          AND catalogue.channel = evidence.channel
          AND evidence.contract_version_id = NEW.contract_version_id
          AND evidence.contract_revision = NEW.contract_revision
          AND evidence.selection_generation = NEW.generation
          AND evidence.external_environment = NEW.qualification_environment
          AND evidence.purpose = NEW.qualification_purpose AND evidence.checked_at = latest_checked_at
          AND evidence.actual_result = 'qualified' AND evidence.checked_at <= now() AND evidence.recheck_at > now()
          AND contract.state = 'published' AND contract.revision = evidence.contract_revision
          AND evidence.adapter_identity = contract.contract->>'adapter_identity'
          AND evidence.adapter_version = (contract.contract->>'adapter_version')::integer
          AND catalogue.channel = evidence.channel
          AND NEW.snapshot->>'catalogue_id' = NEW.catalogue_id::text
          AND NEW.snapshot->>'contract_version_id' = NEW.contract_version_id::text
          AND NEW.snapshot->>'contract_revision' = NEW.contract_revision::text
          AND NEW.snapshot->>'generation' = NEW.generation::text
          AND NEW.snapshot->>'qualification_reference' = evidence.id::text
          AND NEW.snapshot->>'qualification_environment' = evidence.external_environment
          AND NEW.snapshot->>'qualification_purpose' = evidence.purpose
    ) THEN
        RAISE EXCEPTION 'Effective communication history requires exact current qualification evidence';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER communication_effective_history_qualification_guard
    BEFORE INSERT ON communication_channel_effective_contract_history
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_effective_history_guard();

CREATE OR REPLACE FUNCTION cbms_communication_effective_contract_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_generation bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Effective communication contract selection is preserved'; END IF;
    expected_generation := CASE WHEN TG_OP = 'INSERT' THEN 1 ELSE OLD.generation + 1 END;
    IF (TG_OP = 'INSERT' AND NEW.generation <> 1) OR
       (TG_OP = 'UPDATE' AND (NEW.catalogue_id IS DISTINCT FROM OLD.catalogue_id OR NEW.generation <> expected_generation)) OR
       NOT EXISTS (
           SELECT 1 FROM communication_channel_catalogues catalogue
           JOIN communication_channel_contract_versions contract
             ON contract.catalogue_id = catalogue.id AND contract.id = NEW.contract_version_id
           JOIN communication_channel_effective_contract_history history
             ON history.catalogue_id = NEW.catalogue_id AND history.generation = NEW.generation
            AND history.contract_version_id = NEW.contract_version_id AND history.contract_revision = NEW.contract_revision
           WHERE catalogue.id = NEW.catalogue_id AND catalogue.state <> 'archived'
             AND contract.state = 'published' AND contract.revision = NEW.contract_revision
             AND history.action = 'selected' AND history.actor_reference = NEW.actor_reference
             AND history.reason = NEW.reason
             AND history.qualification_evidence_id = NEW.qualification_evidence_id
             AND history.qualification_environment = NEW.qualification_environment
             AND history.qualification_purpose = NEW.qualification_purpose
             AND history.snapshot->>'catalogue_id' = NEW.catalogue_id::text
             AND history.snapshot->>'contract_version_id' = NEW.contract_version_id::text
             AND history.snapshot->>'contract_revision' = NEW.contract_revision::text
             AND history.snapshot->>'generation' = NEW.generation::text
             AND history.snapshot->>'qualification_reference' = NEW.qualification_evidence_id::text
             AND history.snapshot->>'qualification_environment' = NEW.qualification_environment
             AND history.snapshot->>'qualification_purpose' = NEW.qualification_purpose
       ) THEN RAISE EXCEPTION 'Invalid effective communication contract selection or missing history'; END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION cbms_communication_catalogue_activation_qualification_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'UPDATE' OR NEW.state <> 'active' OR OLD.state = 'active' THEN RETURN NEW; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM communication_channel_effective_contracts selected
        JOIN communication_channel_contract_versions contract
          ON contract.id = selected.contract_version_id AND contract.catalogue_id = selected.catalogue_id
        JOIN communication_channel_qualification_evidence evidence
          ON evidence.id = selected.qualification_evidence_id
         AND evidence.catalogue_id = selected.catalogue_id
         AND evidence.contract_version_id = selected.contract_version_id
         AND evidence.contract_revision = selected.contract_revision
         AND evidence.selection_generation = selected.generation
         AND evidence.external_environment = selected.qualification_environment
         AND evidence.purpose = selected.qualification_purpose
        WHERE selected.catalogue_id = NEW.id AND contract.state = 'published'
          AND contract.revision = selected.contract_revision AND evidence.actual_result = 'qualified'
          AND evidence.checked_at <= now() AND evidence.recheck_at > now()
          AND evidence.channel = NEW.channel
          AND evidence.adapter_identity = contract.contract->>'adapter_identity'
          AND evidence.adapter_version = (contract.contract->>'adapter_version')::integer
          AND evidence.checked_at = (
              SELECT max(latest.checked_at) FROM communication_channel_qualification_evidence latest
              WHERE latest.catalogue_id = selected.catalogue_id
                AND latest.contract_version_id = selected.contract_version_id
                AND latest.contract_revision = selected.contract_revision
                AND latest.selection_generation = selected.generation
                AND latest.external_environment = selected.qualification_environment
                AND latest.purpose = selected.qualification_purpose
                AND latest.channel = NEW.channel
                AND latest.adapter_identity = evidence.adapter_identity
                AND latest.adapter_version = evidence.adapter_version
          )
          AND 1 = (
              SELECT count(*) FROM communication_channel_qualification_evidence unique_latest
              WHERE unique_latest.catalogue_id = selected.catalogue_id
                AND unique_latest.contract_version_id = selected.contract_version_id
                AND unique_latest.contract_revision = selected.contract_revision
                AND unique_latest.selection_generation = selected.generation
                AND unique_latest.external_environment = selected.qualification_environment
                AND unique_latest.purpose = selected.qualification_purpose
                AND unique_latest.channel = NEW.channel
                AND unique_latest.adapter_identity = evidence.adapter_identity
                AND unique_latest.adapter_version = evidence.adapter_version
                AND unique_latest.checked_at = evidence.checked_at
          )
    ) THEN
        RAISE EXCEPTION 'Active communication channel requires current qualified selection evidence';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER communication_catalogue_activation_qualification_guard
    BEFORE UPDATE OF state ON communication_channel_catalogues
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_catalogue_activation_qualification_guard();

CREATE FUNCTION cbms_provider_route_channel_qualification_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_adapter_identity text;
DECLARE expected_adapter_version integer;
BEGIN
    IF TG_OP <> 'UPDATE' OR NEW.state <> 'active' OR OLD.state = 'active'
       OR NEW.configuration_type <> 'route' THEN RETURN NEW; END IF;

    SELECT definition.details->>'identity', (definition.details->>'version')::integer
    INTO expected_adapter_identity, expected_adapter_version
    FROM communication_provider_configurations connection
    JOIN communication_provider_configurations definition
      ON definition.id = connection.provider_definition_id
    WHERE connection.id = NEW.connection_id AND connection.configuration_type = 'provider_connection'
      AND definition.configuration_type = 'provider_definition' AND definition.state = 'active';
    IF expected_adapter_identity IS NULL OR expected_adapter_version IS NULL THEN
        RAISE EXCEPTION 'Provider Route adapter is unavailable';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM communication_provider_configuration_qualification_evidence provider_evidence
        JOIN communication_channel_contract_versions contract
          ON contract.id = NEW.channel_contract_version_id
        JOIN communication_channel_catalogues catalogue
          ON catalogue.id = contract.catalogue_id
        JOIN communication_channel_effective_contracts selected
          ON selected.catalogue_id = catalogue.id
        JOIN communication_channel_qualification_evidence channel_evidence
          ON channel_evidence.id = selected.qualification_evidence_id
         AND channel_evidence.catalogue_id = selected.catalogue_id
         AND channel_evidence.contract_version_id = selected.contract_version_id
         AND channel_evidence.contract_revision = selected.contract_revision
         AND channel_evidence.selection_generation = selected.generation
         AND channel_evidence.external_environment = selected.qualification_environment
         AND channel_evidence.purpose = selected.qualification_purpose
        WHERE provider_evidence.configuration_id = NEW.id
          AND provider_evidence.configuration_version = OLD.version
          AND provider_evidence.channel = NEW.channel AND provider_evidence.purpose = NEW.purpose
          AND provider_evidence.adapter_identity = expected_adapter_identity
          AND provider_evidence.adapter_version = expected_adapter_version
          AND provider_evidence.actual_result = 'qualified' AND provider_evidence.checked_at <= now()
          AND provider_evidence.recheck_at > now() AND provider_evidence.provider_rights_reference IS NOT NULL
          AND provider_evidence.checked_at = (
              SELECT max(latest.checked_at) FROM communication_provider_configuration_qualification_evidence latest
              WHERE latest.configuration_id = NEW.id AND latest.configuration_version = OLD.version
                AND latest.channel = NEW.channel AND latest.purpose = NEW.purpose
                AND latest.adapter_identity = expected_adapter_identity
                AND latest.adapter_version = expected_adapter_version
          )
          AND 1 = (
              SELECT count(*) FROM communication_provider_configuration_qualification_evidence unique_latest
              WHERE unique_latest.configuration_id = NEW.id AND unique_latest.configuration_version = OLD.version
                AND unique_latest.channel = NEW.channel AND unique_latest.purpose = NEW.purpose
                AND unique_latest.adapter_identity = expected_adapter_identity
                AND unique_latest.adapter_version = expected_adapter_version
                AND unique_latest.checked_at = provider_evidence.checked_at
          )
          AND contract.catalogue_id = selected.catalogue_id AND contract.state = 'published'
          AND contract.revision = NEW.channel_contract_revision
          AND selected.contract_version_id = NEW.channel_contract_version_id
          AND selected.contract_revision = NEW.channel_contract_revision
          AND catalogue.channel = NEW.channel AND catalogue.state = 'active'
          AND selected.qualification_environment = provider_evidence.external_environment
          AND selected.qualification_purpose = provider_evidence.purpose
          AND selected.qualification_purpose = NEW.purpose
          AND channel_evidence.channel = NEW.channel AND channel_evidence.actual_result = 'qualified'
          AND channel_evidence.checked_at <= now() AND channel_evidence.recheck_at > now()
          AND channel_evidence.adapter_identity = contract.contract->>'adapter_identity'
          AND channel_evidence.adapter_version = (contract.contract->>'adapter_version')::integer
          AND channel_evidence.checked_at = (
              SELECT max(latest.checked_at) FROM communication_channel_qualification_evidence latest
              WHERE latest.catalogue_id = selected.catalogue_id
                AND latest.contract_version_id = selected.contract_version_id
                AND latest.contract_revision = selected.contract_revision
                AND latest.selection_generation = selected.generation
                AND latest.channel = NEW.channel
                AND latest.external_environment = provider_evidence.external_environment
                AND latest.adapter_identity = contract.contract->>'adapter_identity'
                AND latest.adapter_version = (contract.contract->>'adapter_version')::integer
                AND latest.purpose = NEW.purpose
          )
          AND 1 = (
              SELECT count(*) FROM communication_channel_qualification_evidence unique_latest
              WHERE unique_latest.catalogue_id = selected.catalogue_id
                AND unique_latest.contract_version_id = selected.contract_version_id
                AND unique_latest.contract_revision = selected.contract_revision
                AND unique_latest.selection_generation = selected.generation
                AND unique_latest.channel = NEW.channel
                AND unique_latest.external_environment = provider_evidence.external_environment
                AND unique_latest.adapter_identity = contract.contract->>'adapter_identity'
                AND unique_latest.adapter_version = (contract.contract->>'adapter_version')::integer
                AND unique_latest.purpose = NEW.purpose
                AND unique_latest.checked_at = channel_evidence.checked_at
          )
    ) THEN
        RAISE EXCEPTION 'Provider Route requires its selected current channel qualification evidence';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER communication_provider_route_channel_qualification_guard
    BEFORE UPDATE OF state ON communication_provider_configurations
    FOR EACH ROW EXECUTE FUNCTION cbms_provider_route_channel_qualification_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_channel_effective_contracts WHERE qualification_evidence_id IS NOT NULL) OR
       EXISTS (SELECT 1 FROM communication_channel_effective_contract_history WHERE qualification_evidence_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Bound channel qualification history prevents rollback';
    END IF;
END $$;

DROP TRIGGER IF EXISTS communication_catalogue_activation_qualification_guard ON communication_channel_catalogues;
DROP FUNCTION IF EXISTS cbms_communication_catalogue_activation_qualification_guard();
DROP TRIGGER IF EXISTS communication_provider_route_channel_qualification_guard ON communication_provider_configurations;
DROP FUNCTION IF EXISTS cbms_provider_route_channel_qualification_guard();
DROP TRIGGER IF EXISTS communication_effective_history_qualification_guard ON communication_channel_effective_contract_history;
DROP TRIGGER IF EXISTS communication_effective_qualification_guard ON communication_channel_effective_contracts;
DROP FUNCTION IF EXISTS cbms_communication_effective_qualification_guard();
ALTER TABLE communication_channel_effective_contract_history
    DROP CONSTRAINT IF EXISTS communication_effective_history_qualification_exact,
    DROP CONSTRAINT IF EXISTS communication_effective_history_qualification_required,
    DROP COLUMN IF EXISTS qualification_evidence_id,
    DROP COLUMN IF EXISTS qualification_environment,
    DROP COLUMN IF EXISTS qualification_purpose;
ALTER TABLE communication_channel_effective_contracts
    DROP CONSTRAINT IF EXISTS communication_effective_qualification_exact,
    DROP CONSTRAINT IF EXISTS communication_effective_qualification_required,
    DROP COLUMN IF EXISTS qualification_evidence_id,
    DROP COLUMN IF EXISTS qualification_environment,
    DROP COLUMN IF EXISTS qualification_purpose;
ALTER TABLE communication_channel_qualification_evidence
    DROP CONSTRAINT IF EXISTS communication_qualification_selection_binding;

CREATE OR REPLACE FUNCTION cbms_communication_effective_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Communication effective contract history is append only'; END IF;
    RETURN NEW;
END $$;

CREATE OR REPLACE FUNCTION cbms_communication_effective_contract_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_generation bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Effective communication contract selection is preserved'; END IF;
    expected_generation := CASE WHEN TG_OP = 'INSERT' THEN 1 ELSE OLD.generation + 1 END;
    IF (TG_OP = 'INSERT' AND NEW.generation <> 1) OR
       (TG_OP = 'UPDATE' AND (NEW.catalogue_id IS DISTINCT FROM OLD.catalogue_id OR NEW.generation <> expected_generation)) OR
       NOT EXISTS (
           SELECT 1 FROM communication_channel_catalogues catalogue
           JOIN communication_channel_contract_versions contract
             ON contract.catalogue_id = catalogue.id AND contract.id = NEW.contract_version_id
           JOIN communication_channel_effective_contract_history history
             ON history.catalogue_id = NEW.catalogue_id AND history.generation = NEW.generation
            AND history.contract_version_id = NEW.contract_version_id AND history.contract_revision = NEW.contract_revision
           WHERE catalogue.id = NEW.catalogue_id AND catalogue.state <> 'archived'
             AND contract.state = 'published' AND contract.revision = NEW.contract_revision
             AND history.action = 'selected' AND history.actor_reference = NEW.actor_reference
             AND history.reason = NEW.reason
             AND history.snapshot->>'catalogue_id' = NEW.catalogue_id::text
             AND history.snapshot->>'contract_version_id' = NEW.contract_version_id::text
             AND history.snapshot->>'contract_revision' = NEW.contract_revision::text
             AND history.snapshot->>'generation' = NEW.generation::text
       ) THEN RAISE EXCEPTION 'Invalid effective communication contract selection or missing history'; END IF;
    RETURN NEW;
END $$;
SQL);
    }
};
