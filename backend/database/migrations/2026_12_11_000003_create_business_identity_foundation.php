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
        Schema::create('business_legal_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('legal_name', 255);
            $table->string('legal_form', 100);
            $table->timestampsTz(6);
        });
        DB::statement('ALTER TABLE business_legal_identities ADD CONSTRAINT business_legal_complete CHECK (length(btrim(legal_name)) > 0 AND length(btrim(legal_form)) > 0)');

        Schema::create('business_professional_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('trading_name', 255);
            $table->uuid('legal_identity_id')->nullable();
            $table->timestampsTz(6);
            $table->foreign('legal_identity_id')->references('id')->on('business_legal_identities')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE business_professional_identities ADD CONSTRAINT business_professional_complete CHECK (length(btrim(trading_name)) > 0)');

        Schema::create('business_entities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->uuid('parent_organization_id')->nullable();
            $table->uuid('professional_identity_id')->unique();
            $table->string('state', 25);
            $table->unsignedBigInteger('version');
            $table->uuid('lifecycle_operation_id')->nullable();
            $table->string('lifecycle_actor', 150)->nullable();
            $table->string('lifecycle_reason', 500)->nullable();
            $table->string('lifecycle_approval_reference', 150)->nullable();
            $table->timestampTz('lifecycle_effective_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->foreign('professional_identity_id')->references('id')->on('business_professional_identities')->restrictOnDelete();
            $table->unique(['id', 'kind']);
        });
        DB::statement('ALTER TABLE business_entities ADD CONSTRAINT business_exact_parent_fk FOREIGN KEY (parent_organization_id) REFERENCES business_entities (id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE business_entities ADD CONSTRAINT business_shape CHECK (kind IN ('provider', 'organization', 'distributor', 'shop') AND ((kind IN ('distributor', 'shop')) = (parent_organization_id IS NOT NULL)) AND state IN ('Draft', 'Pending Verification', 'Active', 'Suspended', 'Deactivated', 'Closed') AND version > 0)");

        Schema::create('tenant_contexts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->unique();
            $table->timestampTz('created_at', 6);
            $table->foreign('organization_id')->references('id')->on('business_entities')->restrictOnDelete();
        });
        Schema::create('service_provider_relationships', function (Blueprint $table): void {
            $table->uuid('organization_id')->primary();
            $table->string('provider_kind', 10);
            $table->uuid('sub_portal_id')->nullable();
            $table->unsignedBigInteger('version');
            $table->timestampTz('effective_at', 6);
            $table->foreign('organization_id')->references('id')->on('business_entities')->restrictOnDelete();
            $table->foreign('sub_portal_id')->references('id')->on('business_entities')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE service_provider_relationships ADD CONSTRAINT exact_provider CHECK (version > 0 AND ((provider_kind = 'main' AND sub_portal_id IS NULL) OR (provider_kind = 'sub' AND sub_portal_id IS NOT NULL)))");

        Schema::create('business_lifecycle_history', function (Blueprint $table): void {
            $table->uuid('operation_id')->primary();
            $table->uuid('business_id');
            $table->string('prior_state', 25);
            $table->string('next_state', 25);
            $table->unsignedBigInteger('version');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->string('approval_reference', 150)->nullable();
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('business_id')->references('id')->on('business_entities')->restrictOnDelete();
            $table->unique(['business_id', 'version']);
        });

        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_business_identity_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.id <> OLD.id OR NEW.kind <> OLD.kind OR NEW.parent_organization_id IS DISTINCT FROM OLD.parent_organization_id OR NEW.professional_identity_id <> OLD.professional_identity_id THEN
            RAISE EXCEPTION 'Business identity and structural parent are immutable';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.state <> 'Draft' OR NEW.version <> 1 THEN
        RAISE EXCEPTION 'Business foundation begins in Draft';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER business_identity_immutable BEFORE INSERT OR UPDATE ON business_entities FOR EACH ROW EXECUTE FUNCTION cbms_business_identity_guard();
CREATE FUNCTION cbms_business_identity_no_delete() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Business identity requires preservation'; END $$;
CREATE TRIGGER business_identity_preserved BEFORE DELETE ON business_entities FOR EACH ROW EXECUTE FUNCTION cbms_business_identity_no_delete();

CREATE FUNCTION cbms_ownership_exact_business() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND (NEW.id <> OLD.id OR NEW.business_id <> OLD.business_id OR NEW.business_type <> OLD.business_type) THEN
        RAISE EXCEPTION 'Ownership Set business binding is immutable';
    END IF;
    IF NEW.business_type <> 'main' AND NOT EXISTS (
        SELECT 1 FROM business_entities WHERE id = NEW.business_id AND kind = NEW.business_type
    ) THEN
        RAISE EXCEPTION 'Ownership Registry target is not an exact Business Identity';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER ownership_exact_business BEFORE INSERT OR UPDATE ON ownership_sets FOR EACH ROW EXECUTE FUNCTION cbms_ownership_exact_business();

CREATE FUNCTION cbms_business_relationship_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE entity_kind text;
BEGIN
    IF TG_TABLE_NAME = 'tenant_contexts' THEN
        SELECT kind INTO entity_kind FROM business_entities WHERE id = NEW.organization_id FOR SHARE;
        IF entity_kind IS DISTINCT FROM 'organization' OR (TG_OP = 'UPDATE' AND (NEW.id <> OLD.id OR NEW.organization_id <> OLD.organization_id)) THEN
            RAISE EXCEPTION 'Tenant requires one immutable Organization';
        END IF;
    ELSE
        SELECT kind INTO entity_kind FROM business_entities WHERE id = NEW.organization_id FOR SHARE;
        IF entity_kind IS DISTINCT FROM 'organization' THEN
            RAISE EXCEPTION 'Service relationship requires Organization';
        END IF;
        IF NEW.provider_kind = 'sub' THEN
            SELECT kind INTO entity_kind FROM business_entities WHERE id = NEW.sub_portal_id FOR SHARE;
            IF entity_kind IS DISTINCT FROM 'provider' THEN
                RAISE EXCEPTION 'Service relationship requires exact Sub-Portal';
            END IF;
        END IF;
        IF TG_OP = 'UPDATE' AND (NEW.organization_id <> OLD.organization_id OR NEW.version <> OLD.version + 1) THEN
            RAISE EXCEPTION 'Provider relationship identity/version failure';
        END IF;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER tenant_exact_organization BEFORE INSERT OR UPDATE ON tenant_contexts FOR EACH ROW EXECUTE FUNCTION cbms_business_relationship_guard();
CREATE TRIGGER provider_exact_relationship BEFORE INSERT OR UPDATE ON service_provider_relationships FOR EACH ROW EXECUTE FUNCTION cbms_business_relationship_guard();

CREATE FUNCTION cbms_business_foundation_protected() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Foundation relationship mutation requires its owning operation'; END $$;
CREATE TRIGGER tenant_no_delete BEFORE DELETE ON tenant_contexts FOR EACH ROW EXECUTE FUNCTION cbms_business_foundation_protected();
CREATE TRIGGER provider_no_change BEFORE UPDATE OR DELETE ON service_provider_relationships FOR EACH ROW EXECUTE FUNCTION cbms_business_foundation_protected();
CREATE TRIGGER professional_no_change BEFORE UPDATE ON business_professional_identities FOR EACH ROW EXECUTE FUNCTION cbms_business_foundation_protected();

CREATE FUNCTION cbms_business_complete() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE legal_id uuid; parent_kind text;
BEGIN
    SELECT legal_identity_id INTO legal_id FROM business_professional_identities WHERE id = NEW.professional_identity_id;
    IF NEW.kind IN ('provider', 'organization') AND legal_id IS NULL THEN
        RAISE EXCEPTION 'Required legal identity is absent';
    END IF;
    IF NEW.kind = 'organization' AND (NOT EXISTS (SELECT 1 FROM tenant_contexts WHERE organization_id = NEW.id) OR NOT EXISTS (SELECT 1 FROM service_provider_relationships WHERE organization_id = NEW.id)) THEN
        RAISE EXCEPTION 'Organization Tenant and Provider are required';
    END IF;
    IF NEW.parent_organization_id IS NOT NULL THEN
        SELECT kind INTO parent_kind FROM business_entities WHERE id = NEW.parent_organization_id;
        IF parent_kind IS DISTINCT FROM 'organization' OR NOT EXISTS (SELECT 1 FROM tenant_contexts WHERE organization_id = NEW.parent_organization_id) THEN
            RAISE EXCEPTION 'Unit requires established exact Parent Organization';
        END IF;
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER business_complete AFTER INSERT OR UPDATE ON business_entities DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_business_complete();

CREATE FUNCTION cbms_business_lifecycle() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.state = OLD.state THEN
        IF NEW.version <> OLD.version OR NEW.lifecycle_operation_id IS DISTINCT FROM OLD.lifecycle_operation_id THEN
            RAISE EXCEPTION 'Lifecycle version must track a transition';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.version <> OLD.version + 1 OR NEW.lifecycle_operation_id IS NULL OR length(btrim(coalesce(NEW.lifecycle_actor, ''))) = 0 OR length(btrim(coalesce(NEW.lifecycle_reason, ''))) = 0 OR NEW.lifecycle_effective_at IS NULL OR NOT (
        (OLD.state = 'Draft' AND NEW.state IN ('Pending Verification', 'Active', 'Closed')) OR
        (OLD.state = 'Pending Verification' AND NEW.state IN ('Active', 'Closed')) OR
        (OLD.state = 'Active' AND NEW.state IN ('Suspended', 'Deactivated', 'Closed')) OR
        (OLD.state = 'Suspended' AND NEW.state IN ('Active', 'Deactivated', 'Closed')) OR
        (OLD.state = 'Deactivated' AND NEW.state IN ('Active', 'Closed'))
    ) THEN
        RAISE EXCEPTION 'Invalid business lifecycle transition';
    END IF;
    IF OLD.kind = 'organization' AND EXISTS (SELECT 1 FROM business_entities WHERE parent_organization_id = OLD.id AND state <> 'Closed') THEN
        RAISE EXCEPTION 'Parent lifecycle requires coordinated child operation';
    END IF;
    INSERT INTO business_lifecycle_history (operation_id, business_id, prior_state, next_state, version, actor_reference, reason, approval_reference, effective_at, recorded_at)
    VALUES (NEW.lifecycle_operation_id, NEW.id, OLD.state, NEW.state, NEW.version, NEW.lifecycle_actor, NEW.lifecycle_reason, NEW.lifecycle_approval_reference, NEW.lifecycle_effective_at, clock_timestamp());
    RETURN NEW;
END $$;
CREATE TRIGGER business_lifecycle_transition BEFORE UPDATE ON business_entities FOR EACH ROW EXECUTE FUNCTION cbms_business_lifecycle();
CREATE FUNCTION cbms_business_history_immutable() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Business lifecycle History is append only'; END $$;
CREATE TRIGGER business_history_immutable BEFORE UPDATE OR DELETE ON business_lifecycle_history FOR EACH ROW EXECUTE FUNCTION cbms_business_history_immutable();
SQL);

        // A later qualified runtime role is not the table owner. Until its exact
        // evaluator-bound policies exist, every runtime row operation is denied.
        foreach (['business_legal_identities', 'business_professional_identities', 'business_entities', 'tenant_contexts', 'service_provider_relationships', 'business_lifecycle_history'] as $table) {
            DB::statement('ALTER TABLE '.$table.' ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER ownership_exact_business ON ownership_sets');
        Schema::dropIfExists('business_lifecycle_history');
        Schema::dropIfExists('service_provider_relationships');
        Schema::dropIfExists('tenant_contexts');
        Schema::dropIfExists('business_entities');
        Schema::dropIfExists('business_professional_identities');
        Schema::dropIfExists('business_legal_identities');
        foreach (['cbms_business_history_immutable', 'cbms_business_lifecycle', 'cbms_business_complete', 'cbms_business_foundation_protected', 'cbms_business_relationship_guard', 'cbms_business_identity_guard', 'cbms_business_identity_no_delete', 'cbms_ownership_exact_business'] as $function) {
            DB::statement('DROP FUNCTION IF EXISTS '.$function.'()');
        }
    }
};
