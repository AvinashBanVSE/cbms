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
        DB::statement('CREATE SEQUENCE cbms_user_code_sequence MINVALUE 1 MAXVALUE 6760000 NO CYCLE');
        Schema::create('user_masters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('user_code', 6)->unique()->nullable();
            $table->string('email', 254);
            $table->boolean('email_verified')->default(false);
            $table->boolean('email_login_enabled')->default(true);
            $table->string('username', 60)->nullable();
            $table->boolean('username_login_enabled')->default(false);
            $table->string('mobile', 10)->nullable();
            $table->boolean('mobile_verified')->default(false);
            $table->boolean('mobile_login_enabled')->default(false);
            $table->string('state', 25)->default('Pending Verification');
            $table->unsignedBigInteger('version')->default(1);
            $table->uuid('lifecycle_operation_id')->nullable();
            $table->string('lifecycle_actor', 150)->nullable();
            $table->string('lifecycle_reason', 500)->nullable();
            $table->timestampTz('lifecycle_at', 6)->nullable();
            $table->timestampsTz(6);
        });
        DB::statement('CREATE UNIQUE INDEX user_email_normalized ON user_masters (lower(email))');
        DB::statement('CREATE UNIQUE INDEX user_username_normalized ON user_masters (lower(username)) WHERE username IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX user_mobile_unique ON user_masters (mobile) WHERE mobile IS NOT NULL');
        DB::statement("ALTER TABLE user_masters ADD CONSTRAINT user_identity_shape CHECK (length(btrim(email)) > 3 AND position('@' in email) > 1 AND position('.' in split_part(email, '@', 2)) > 1 AND email = btrim(email) AND email !~ '[[:space:]]' AND (username IS NULL OR username ~ '^[A-Za-z0-9._-]{3,60}$') AND (mobile IS NULL OR mobile ~ '^[0-9]{10}$') AND (username_login_enabled = false OR username IS NOT NULL) AND (mobile_login_enabled = false OR (mobile IS NOT NULL AND mobile_verified)) AND (email_login_enabled = false OR email_verified OR state IN ('Pending Verification','Terminated')) AND ((email_login_enabled AND email_verified) OR username_login_enabled OR mobile_login_enabled OR state IN ('Pending Verification','Terminated')) AND state IN ('Pending Verification','Active','Locked','Suspended','Deactivated','Terminated') AND version > 0)");
        Schema::create('user_account_history', function (Blueprint $table): void {
            $table->uuid('operation_id')->primary();
            $table->uuid('user_id');
            $table->string('prior_state', 25);
            $table->string('next_state', 25);
            $table->unsignedBigInteger('version');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->unique(['user_id', 'version']);
        });
        Schema::create('reserved_usernames', function (Blueprint $table): void {
            $table->string('name', 60)->primary();
        });
        DB::statement('ALTER TABLE reserved_usernames ADD CONSTRAINT reserved_name_shape CHECK (name = lower(name) AND name ~ \'^[a-z0-9._-]{3,60}$\')');
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_user_identity_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE allocation bigint; prefix bigint;
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.user_code IS NOT NULL OR NEW.state <> 'Pending Verification' OR NEW.version <> 1 THEN
            RAISE EXCEPTION 'User identity must be system allocated';
        END IF;
        allocation := nextval('cbms_user_code_sequence') - 1;
        prefix := allocation / 10000;
        NEW.user_code := chr(65 + (prefix / 26)::integer) || chr(65 + (prefix % 26)::integer) || lpad((allocation % 10000)::text, 4, '0');
    ELSIF TG_OP = 'UPDATE' THEN
        IF NEW.id <> OLD.id OR NEW.user_code <> OLD.user_code OR (OLD.state = 'Terminated' AND NEW.state <> OLD.state) THEN
            RAISE EXCEPTION 'User identity is immutable';
        END IF;
        IF NEW.state <> OLD.state THEN
            IF NEW.state = 'Terminated' AND (
                EXISTS (SELECT 1 FROM protected_root_identity WHERE account_id = NEW.id) OR
                EXISTS (SELECT 1 FROM administrative_designations WHERE account_id = NEW.id)
            ) THEN RAISE EXCEPTION 'Required administrator cannot be terminated'; END IF;
            IF NOT ((OLD.state = 'Pending Verification' AND NEW.state IN ('Active','Terminated')) OR
                (OLD.state = 'Active' AND NEW.state IN ('Locked','Suspended','Deactivated','Terminated')) OR
                (OLD.state = 'Locked' AND NEW.state IN ('Active','Suspended','Deactivated','Terminated')) OR
                (OLD.state = 'Suspended' AND NEW.state IN ('Active','Deactivated','Terminated')) OR
                (OLD.state = 'Deactivated' AND NEW.state IN ('Active','Terminated'))) OR
                NEW.version <> OLD.version + 1 OR NEW.lifecycle_operation_id IS NULL OR
                NEW.lifecycle_actor IS NULL OR length(btrim(NEW.lifecycle_actor)) = 0 OR
                NEW.lifecycle_reason IS NULL OR length(btrim(NEW.lifecycle_reason)) = 0 OR NEW.lifecycle_at IS NULL THEN
                RAISE EXCEPTION 'Invalid account transition';
            END IF;
        ELSIF NEW.version <> OLD.version OR NEW.lifecycle_operation_id IS DISTINCT FROM OLD.lifecycle_operation_id THEN
            RAISE EXCEPTION 'Account transition evidence is immutable';
        END IF;
    END IF;
    IF NEW.username IS NOT NULL AND EXISTS (SELECT 1 FROM reserved_usernames WHERE name = lower(NEW.username)) THEN
        RAISE EXCEPTION 'Reserved username';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER user_identity_guard BEFORE INSERT OR UPDATE ON user_masters FOR EACH ROW EXECUTE FUNCTION cbms_user_identity_guard();
CREATE FUNCTION cbms_user_no_delete() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'User identity is preserved'; END $$;
CREATE TRIGGER user_identity_preserved BEFORE DELETE ON user_masters FOR EACH ROW EXECUTE FUNCTION cbms_user_no_delete();
CREATE FUNCTION cbms_account_history_required() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM user_account_history WHERE user_id = NEW.id AND operation_id = NEW.lifecycle_operation_id
        AND prior_state = OLD.state AND next_state = NEW.state AND version = NEW.version
        AND actor_reference = NEW.lifecycle_actor AND reason = NEW.lifecycle_reason AND effective_at = NEW.lifecycle_at) THEN
        RAISE EXCEPTION 'Account transition requires exact independent history';
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER account_history_required AFTER UPDATE ON user_masters DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW WHEN (OLD.state IS DISTINCT FROM NEW.state) EXECUTE FUNCTION cbms_account_history_required();
CREATE FUNCTION cbms_account_history_preserved() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Account history is append only'; END $$;
CREATE TRIGGER account_history_preserved BEFORE UPDATE OR DELETE ON user_account_history FOR EACH ROW EXECUTE FUNCTION cbms_account_history_preserved();
SQL);
        Schema::create('main_account_bindings', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('portal_id');
            $table->timestampTz('created_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('portal_id')->references('id')->on('main_portal_identity')->restrictOnDelete();
            $table->unique(['user_id', 'portal_id']);
        });
        Schema::create('provider_account_bindings', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('provider_id');
            $table->timestampTz('created_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('provider_id')->references('id')->on('business_entities')->restrictOnDelete();
            $table->unique(['user_id', 'provider_id']);
        });
        Schema::create('customer_account_bindings', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('organization_id');
            $table->timestampTz('created_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('organization_id')->references('id')->on('business_entities')->restrictOnDelete();
            $table->unique(['user_id', 'organization_id']);
        });
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_account_binding_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_kind text; target uuid;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND NEW IS DISTINCT FROM OLD) THEN
        RAISE EXCEPTION 'Account binding cannot be transferred or removed';
    END IF;
    IF TG_OP = 'UPDATE' THEN RETURN NEW; END IF;
    IF TG_TABLE_NAME = 'provider_account_bindings' THEN expected_kind := 'provider'; target := NEW.provider_id;
    ELSIF TG_TABLE_NAME = 'customer_account_bindings' THEN expected_kind := 'organization'; target := NEW.organization_id;
    ELSE expected_kind := 'main'; target := NEW.portal_id; END IF;
    PERFORM 1 FROM user_masters WHERE id = NEW.user_id FOR UPDATE;
    IF expected_kind <> 'main' AND NOT EXISTS (SELECT 1 FROM business_entities WHERE id = target AND kind = expected_kind) THEN
        RAISE EXCEPTION 'Incorrect account target';
    END IF;
    IF EXISTS (SELECT 1 FROM main_account_bindings WHERE user_id = NEW.user_id) OR
       EXISTS (SELECT 1 FROM provider_account_bindings WHERE user_id = NEW.user_id) OR
       EXISTS (SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.user_id) THEN
        RAISE EXCEPTION 'Account already bound';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER main_binding_guard BEFORE INSERT OR UPDATE OR DELETE ON main_account_bindings FOR EACH ROW EXECUTE FUNCTION cbms_account_binding_guard();
CREATE TRIGGER provider_binding_guard BEFORE INSERT OR UPDATE OR DELETE ON provider_account_bindings FOR EACH ROW EXECUTE FUNCTION cbms_account_binding_guard();
CREATE TRIGGER customer_binding_guard BEFORE INSERT OR UPDATE OR DELETE ON customer_account_bindings FOR EACH ROW EXECUTE FUNCTION cbms_account_binding_guard();
CREATE FUNCTION cbms_account_binding_required() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF (SELECT (SELECT count(*) FROM main_account_bindings WHERE user_id = NEW.id) +
               (SELECT count(*) FROM provider_account_bindings WHERE user_id = NEW.id) +
               (SELECT count(*) FROM customer_account_bindings WHERE user_id = NEW.id)) <> 1 THEN
        RAISE EXCEPTION 'One exclusive account binding required';
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER account_binding_required AFTER INSERT ON user_masters DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_account_binding_required();
SQL);
        DB::statement('ALTER TABLE protected_root_identity ADD CONSTRAINT root_account_binding_fk FOREIGN KEY (account_id, portal_id) REFERENCES main_account_bindings (user_id, portal_id) DEFERRABLE INITIALLY DEFERRED');
        Schema::create('administrative_designations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('context_kind', 12);
            $table->uuid('business_id');
            $table->uuid('account_id');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestampTz('created_at', 6);
            $table->unique(['context_kind', 'business_id']);
            $table->foreign('account_id')->references('id')->on('user_masters')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE administrative_designations ADD CONSTRAINT designated_context CHECK (context_kind IN ('provider','customer') AND version > 0)");
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_designation_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_kind text; account_state text;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (NEW.id <> OLD.id OR NEW.context_kind <> OLD.context_kind OR NEW.business_id <> OLD.business_id OR NEW.version <> OLD.version + 1)) THEN
        RAISE EXCEPTION 'Designation requires governed replacement';
    END IF;
    expected_kind := CASE WHEN NEW.context_kind = 'customer' THEN 'organization' ELSE 'provider' END;
    SELECT state INTO account_state FROM user_masters WHERE id = NEW.account_id FOR UPDATE;
    IF account_state IS NULL OR (TG_OP = 'UPDATE' AND account_state <> 'Active') OR
       NOT EXISTS (SELECT 1 FROM business_entities WHERE id = NEW.business_id AND kind = expected_kind) OR
       (NEW.context_kind = 'provider' AND NOT EXISTS (SELECT 1 FROM provider_account_bindings WHERE user_id = NEW.account_id AND provider_id = NEW.business_id)) OR
       (NEW.context_kind = 'customer' AND NOT EXISTS (SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.account_id AND organization_id = NEW.business_id)) THEN
        RAISE EXCEPTION 'Designation requires exact eligible binding';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER designation_guard BEFORE INSERT OR UPDATE OR DELETE ON administrative_designations FOR EACH ROW EXECUTE FUNCTION cbms_designation_guard();
SQL);
        Schema::create('user_business_associations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('unit_id');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('ended_at', 6)->nullable();
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('unit_id')->references('id')->on('business_entities')->restrictOnDelete();
            $table->unique(['user_id', 'unit_id']);
        });
        DB::statement('ALTER TABLE user_business_associations ADD CONSTRAINT association_period CHECK (ended_at IS NULL OR ended_at >= created_at)');
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_unit_association_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE parent uuid; account_state text;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (NEW.user_id <> OLD.user_id OR NEW.unit_id <> OLD.unit_id OR NEW.id <> OLD.id OR OLD.ended_at IS NOT NULL)) THEN
        RAISE EXCEPTION 'Association identity and history are preserved';
    END IF;
    SELECT parent_organization_id INTO parent FROM business_entities WHERE id = NEW.unit_id AND kind IN ('distributor','shop');
    SELECT state INTO account_state FROM user_masters WHERE id = NEW.user_id FOR UPDATE;
    IF parent IS NULL OR account_state = 'Terminated' OR NOT EXISTS (
        SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.user_id AND organization_id = parent
    ) THEN RAISE EXCEPTION 'Association requires exact parent Customer account'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER unit_association_guard BEFORE INSERT OR UPDATE OR DELETE ON user_business_associations FOR EACH ROW EXECUTE FUNCTION cbms_unit_association_guard();
SQL);
        Schema::create('credential_identities', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->string('password_hash', 255)->nullable();
            $table->timestampTz('established_at', 6)->nullable();
            $table->unsignedBigInteger('generation')->default(1);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE credential_identities ADD CONSTRAINT credential_establishment_pair CHECK ((password_hash IS NULL) = (established_at IS NULL) AND generation > 0)');
        Schema::create('account_session_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('context_kind', 12);
            $table->uuid('business_id');
            $table->timestampTz('created_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE account_session_identities ADD CONSTRAINT session_context CHECK (context_kind IN ('main','provider','customer'))");
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_session_account_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    IF TG_OP = 'UPDATE' AND (NEW.user_id <> OLD.user_id OR NEW.context_kind <> OLD.context_kind OR NEW.business_id <> OLD.business_id) THEN
        RAISE EXCEPTION 'Session account context is immutable';
    END IF;
    IF NOT ((NEW.context_kind = 'main' AND EXISTS (SELECT 1 FROM main_account_bindings WHERE user_id = NEW.user_id AND portal_id = NEW.business_id)) OR
            (NEW.context_kind = 'provider' AND EXISTS (SELECT 1 FROM provider_account_bindings WHERE user_id = NEW.user_id AND provider_id = NEW.business_id)) OR
            (NEW.context_kind = 'customer' AND EXISTS (SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.user_id AND organization_id = NEW.business_id))) THEN
        RAISE EXCEPTION 'Session requires exact exclusive account';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER session_account_guard BEFORE INSERT OR UPDATE ON account_session_identities FOR EACH ROW EXECUTE FUNCTION cbms_session_account_guard();
SQL);
        foreach (['user_masters', 'user_account_history', 'reserved_usernames', 'main_account_bindings', 'provider_account_bindings', 'customer_account_bindings', 'administrative_designations', 'user_business_associations', 'credential_identities', 'account_session_identities'] as $name) {
            DB::statement("ALTER TABLE $name ENABLE ROW LEVEL SECURITY");
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE protected_root_identity DROP CONSTRAINT root_account_binding_fk');
        foreach (['account_session_identities', 'credential_identities', 'user_business_associations', 'administrative_designations', 'customer_account_bindings', 'provider_account_bindings', 'main_account_bindings', 'reserved_usernames', 'user_account_history', 'user_masters'] as $name) {
            Schema::dropIfExists($name);
        }
        foreach (['cbms_session_account_guard', 'cbms_unit_association_guard', 'cbms_designation_guard', 'cbms_account_binding_required', 'cbms_account_binding_guard', 'cbms_account_history_preserved', 'cbms_account_history_required', 'cbms_user_no_delete', 'cbms_user_identity_guard'] as $name) {
            DB::statement("DROP FUNCTION IF EXISTS $name() CASCADE");
        }
        DB::statement('DROP SEQUENCE cbms_user_code_sequence');
    }
};
