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
        Schema::create('installation_controls', function (Blueprint $table): void {
            $table->uuid('target_id')->primary();
            $table->string('state', 20);
            $table->unsignedBigInteger('generation');
            $table->string('operator_reference', 150)->nullable();
            $table->timestampTz('blocked_until', 6)->nullable();
            $table->timestampTz('installed_at', 6)->nullable();
            $table->timestampsTz(6);
        });
        DB::statement("ALTER TABLE installation_controls ADD CONSTRAINT installation_state CHECK (state IN ('uninitialized', 'preparing', 'installed'))");
        DB::statement("ALTER TABLE installation_controls ADD CONSTRAINT installation_marker CHECK ((state = 'installed') = (installed_at IS NOT NULL) AND generation > 0)");
        DB::statement("CREATE FUNCTION cbms_installation_transition() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.target_id <> OLD.target_id OR OLD.state = 'installed' OR NOT ((OLD.state = NEW.state AND OLD.state IN ('uninitialized', 'preparing')) OR (OLD.state = 'uninitialized' AND NEW.state = 'preparing' AND NEW.generation > OLD.generation) OR (OLD.state = 'preparing' AND NEW.state IN ('uninitialized', 'installed'))) OR NEW.generation < OLD.generation THEN RAISE EXCEPTION 'Invalid installation transition'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER installation_transition BEFORE UPDATE ON installation_controls FOR EACH ROW EXECUTE FUNCTION cbms_installation_transition()');

        Schema::create('owner_masters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('owner_type', 20);
            $table->string('official_name', 255);
            $table->unsignedBigInteger('version');
            $table->timestampsTz(6);
        });
        DB::statement("ALTER TABLE owner_masters ADD CONSTRAINT owner_identity CHECK (owner_type IN ('individual', 'legal_entity') AND length(btrim(official_name)) > 0 AND version > 0)");
        DB::statement("CREATE FUNCTION cbms_owner_id_immutable() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF TG_OP = 'DELETE' OR NEW.id <> OLD.id THEN RAISE EXCEPTION 'Owner ID is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER owner_id_immutable BEFORE UPDATE OR DELETE ON owner_masters FOR EACH ROW EXECUTE FUNCTION cbms_owner_id_immutable()');

        Schema::create('ownership_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('business_type', 30);
            $table->uuid('business_id');
            $table->unsignedBigInteger('version');
            $table->timestampsTz(6);
            $table->unique(['business_type', 'business_id'], 'ownership_exact_business');
        });
        DB::statement("ALTER TABLE ownership_sets ADD CONSTRAINT ownership_business_type CHECK (business_type IN ('main', 'provider', 'organization', 'distributor', 'shop') AND version > 0)");
        Schema::create('ownership_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('set_id');
            $table->uuid('owner_id');
            $table->timestampTz('created_at', 6);
            $table->foreign('set_id')->references('id')->on('ownership_sets')->restrictOnDelete();
            $table->foreign('owner_id')->references('id')->on('owner_masters')->restrictOnDelete();
            $table->unique(['set_id', 'owner_id'], 'ownership_unique_owner');
        });
        DB::statement("CREATE FUNCTION cbms_ownership_minimum() RETURNS trigger LANGUAGE plpgsql AS \$\$ DECLARE checked_id uuid; BEGIN IF TG_TABLE_NAME = 'ownership_sets' THEN checked_id := NEW.id; ELSE checked_id := OLD.set_id; END IF; IF EXISTS (SELECT 1 FROM ownership_sets WHERE id = checked_id) AND NOT EXISTS (SELECT 1 FROM ownership_links WHERE set_id = checked_id) THEN RAISE EXCEPTION 'Recorded ownership requires an owner'; END IF; RETURN NULL; END \$\$");
        DB::statement('CREATE CONSTRAINT TRIGGER ownership_set_minimum AFTER INSERT OR UPDATE ON ownership_sets DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_ownership_minimum()');
        DB::statement('CREATE CONSTRAINT TRIGGER ownership_link_minimum AFTER DELETE OR UPDATE ON ownership_links DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_ownership_minimum()');
        Schema::create('ownership_change_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('link_id');
            $table->uuid('set_id');
            $table->uuid('owner_id');
            $table->string('action', 20);
            $table->string('operation_reference', 150);
            $table->string('actor_reference', 150);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('set_id')->references('id')->on('ownership_sets')->restrictOnDelete();
            $table->foreign('owner_id')->references('id')->on('owner_masters')->restrictOnDelete();
            $table->unique(['link_id', 'action'], 'ownership_one_transition');
        });
        DB::statement("ALTER TABLE ownership_change_history ADD CONSTRAINT ownership_history_action CHECK (action IN ('added', 'removed') AND length(operation_reference) > 0 AND length(actor_reference) > 0)");
        DB::statement("CREATE FUNCTION cbms_ownership_history_guard() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF TG_TABLE_NAME = 'ownership_change_history' THEN RAISE EXCEPTION 'Ownership History is append only'; END IF; IF TG_OP = 'UPDATE' THEN RAISE EXCEPTION 'Ownership Link identity is immutable'; END IF; IF NOT EXISTS (SELECT 1 FROM ownership_change_history WHERE link_id = OLD.id AND set_id = OLD.set_id AND owner_id = OLD.owner_id AND action = 'removed') THEN RAISE EXCEPTION 'Removal requires independent History'; END IF; RETURN OLD; END \$\$");
        DB::statement('CREATE TRIGGER ownership_history_immutable BEFORE UPDATE OR DELETE ON ownership_change_history FOR EACH ROW EXECUTE FUNCTION cbms_ownership_history_guard()');
        DB::statement('CREATE TRIGGER ownership_link_change BEFORE UPDATE OR DELETE ON ownership_links FOR EACH ROW EXECUTE FUNCTION cbms_ownership_history_guard()');

        Schema::create('main_portal_identity', function (Blueprint $table): void {
            $table->unsignedSmallInteger('slot')->primary();
            $table->uuid('id')->unique();
            $table->uuid('target_id')->unique();
            $table->uuid('ownership_set_id')->unique();
            $table->string('legal_name', 255);
            $table->string('legal_form', 100);
            $table->timestampTz('created_at', 6);
            $table->foreign('target_id')->references('target_id')->on('installation_controls')->restrictOnDelete();
            $table->foreign('ownership_set_id')->references('id')->on('ownership_sets')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE main_portal_identity ADD CONSTRAINT portal_singleton CHECK (slot = 1 AND length(btrim(legal_name)) > 0 AND length(btrim(legal_form)) > 0)');
        Schema::create('main_portal_professional_identity', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('portal_id')->unique();
            $table->string('trading_name', 255);
            $table->string('association_reference', 150);
            $table->timestampTz('created_at', 6);
            $table->foreign('portal_id')->references('id')->on('main_portal_identity')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE main_portal_professional_identity ADD CONSTRAINT professional_identity_complete CHECK (length(btrim(trading_name)) > 0 AND length(btrim(association_reference)) > 0)');

        Schema::create('protected_root_identity', function (Blueprint $table): void {
            $table->unsignedSmallInteger('slot')->primary();
            $table->uuid('portal_id')->unique();
            $table->uuid('account_id')->unique();
            $table->uuid('role_id')->unique();
            $table->uuid('assignment_id')->unique();
            $table->timestampTz('created_at', 6);
            $table->foreign('portal_id')->references('id')->on('main_portal_identity')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE protected_root_identity ADD CONSTRAINT protected_root_singleton CHECK (slot = 1)');
        DB::statement("CREATE FUNCTION cbms_immutable_root() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Protected root is immutable'; END \$\$");
        DB::statement('CREATE TRIGGER protected_root_immutable BEFORE UPDATE OR DELETE ON protected_root_identity FOR EACH ROW EXECUTE FUNCTION cbms_immutable_root()');

        Schema::create('deployment_secrets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('target_id');
            $table->unsignedBigInteger('generation');
            $table->string('operator_reference', 150);
            $table->string('verifier_reference', 255)->nullable();
            $table->string('state', 20);
            $table->unsignedSmallInteger('wrong_attempts')->default(0);
            $table->timestampTz('issued_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('consumed_at', 6)->nullable();
            $table->foreign('target_id')->references('target_id')->on('installation_controls')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE deployment_secrets ADD CONSTRAINT deployment_secret_bounds CHECK (state IN ('issued', 'consumed', 'expired', 'revoked') AND generation > 0 AND wrong_attempts <= 5 AND expires_at > issued_at AND expires_at <= issued_at + interval '15 minutes' AND (state <> 'issued' OR (verifier_reference IS NOT NULL AND length(verifier_reference) > 0)) AND length(operator_reference) > 0 AND ((state = 'consumed') = (consumed_at IS NOT NULL)))");
        DB::statement("CREATE UNIQUE INDEX deployment_one_issued ON deployment_secrets (target_id) WHERE state = 'issued'");
        DB::statement("CREATE FUNCTION cbms_secret_transition() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Deployment secret evidence is protected'; END IF; IF NEW.id <> OLD.id OR NEW.target_id <> OLD.target_id OR NEW.generation <> OLD.generation OR NEW.operator_reference <> OLD.operator_reference OR NEW.issued_at <> OLD.issued_at OR NEW.expires_at <> OLD.expires_at OR NEW.wrong_attempts < OLD.wrong_attempts OR (OLD.state <> 'issued' AND (NEW.state <> OLD.state OR NEW.wrong_attempts <> OLD.wrong_attempts OR NEW.consumed_at IS DISTINCT FROM OLD.consumed_at OR NEW.verifier_reference IS NOT NULL)) OR (OLD.state = 'issued' AND ((NEW.state = 'issued' AND NEW.verifier_reference IS DISTINCT FROM OLD.verifier_reference) OR (NEW.state <> 'issued' AND (NEW.state NOT IN ('consumed', 'expired', 'revoked') OR (NEW.verifier_reference IS NOT NULL AND NEW.verifier_reference IS DISTINCT FROM OLD.verifier_reference))))) THEN RAISE EXCEPTION 'Invalid deployment secret transition'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER deployment_secret_transition BEFORE UPDATE OR DELETE ON deployment_secrets FOR EACH ROW EXECUTE FUNCTION cbms_secret_transition()');
        DB::statement("CREATE FUNCTION cbms_installed_integrity() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.state = 'installed' AND NOT EXISTS (SELECT 1 FROM main_portal_identity p JOIN main_portal_professional_identity x ON x.portal_id = p.id JOIN ownership_sets s ON s.id = p.ownership_set_id AND s.business_type = 'main' AND s.business_id = p.id JOIN protected_root_identity r ON r.portal_id = p.id JOIN deployment_secrets d ON d.target_id = p.target_id AND d.state = 'consumed' WHERE p.target_id = NEW.target_id AND EXISTS (SELECT 1 FROM ownership_links l WHERE l.set_id = s.id)) THEN RAISE EXCEPTION 'Incomplete protected installation'; END IF; RETURN NULL; END \$\$");
        DB::statement('CREATE CONSTRAINT TRIGGER installation_integrity AFTER INSERT OR UPDATE ON installation_controls DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_installed_integrity()');
    }

    public function down(): void
    {
        Schema::dropIfExists('deployment_secrets');
        DB::statement('DROP FUNCTION IF EXISTS cbms_secret_transition()');
        Schema::dropIfExists('protected_root_identity');
        DB::statement('DROP FUNCTION IF EXISTS cbms_immutable_root()');
        Schema::dropIfExists('main_portal_professional_identity');
        Schema::dropIfExists('main_portal_identity');
        Schema::dropIfExists('ownership_change_history');
        Schema::dropIfExists('ownership_links');
        DB::statement('DROP FUNCTION IF EXISTS cbms_ownership_history_guard()');
        Schema::dropIfExists('ownership_sets');
        DB::statement('DROP FUNCTION IF EXISTS cbms_ownership_minimum()');
        Schema::dropIfExists('owner_masters');
        DB::statement('DROP FUNCTION IF EXISTS cbms_owner_id_immutable()');
        Schema::dropIfExists('installation_controls');
        DB::statement('DROP FUNCTION IF EXISTS cbms_installed_integrity()');
        DB::statement('DROP FUNCTION IF EXISTS cbms_installation_transition()');
    }
};
