<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE user_masters ALTER COLUMN user_code SET NOT NULL');
        DB::statement("ALTER TABLE user_masters ADD CONSTRAINT user_code_shape CHECK (user_code ~ '^[A-Z]{2}[0-9]{4}$')");
        DB::statement('ALTER TABLE user_masters DROP CONSTRAINT user_identity_shape');
        DB::statement("ALTER TABLE user_masters ADD CONSTRAINT user_identity_shape CHECK (length(btrim(email)) > 3 AND position('@' in email) > 1 AND position('.' in split_part(email, '@', 2)) > 1 AND email = btrim(email) AND email !~ '[[:space:]]' AND (username IS NULL OR username ~ '^[A-Za-z0-9._-]{3,60}$') AND (mobile IS NULL OR mobile ~ '^[0-9]{10}$') AND (username_login_enabled = false OR username IS NOT NULL) AND (mobile_login_enabled = false OR (mobile IS NOT NULL AND mobile_verified)) AND (email_login_enabled = false OR email_verified OR state IN ('Pending Verification','Terminated')) AND ((email_login_enabled AND email_verified) OR username_login_enabled OR mobile_login_enabled OR state IN ('Pending Verification','Terminated')) AND (state IN ('Pending Verification','Terminated') OR email_verified) AND state IN ('Pending Verification','Active','Locked','Suspended','Deactivated','Terminated') AND version > 0)");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_user_identity_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE allocation bigint; prefix bigint;
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.user_code IS NOT NULL OR NEW.state <> 'Pending Verification' OR NEW.version <> 1 OR
           NEW.lifecycle_operation_id IS NOT NULL OR NEW.lifecycle_actor IS NOT NULL OR
           NEW.lifecycle_reason IS NOT NULL OR NEW.lifecycle_at IS NOT NULL THEN
            RAISE EXCEPTION 'User identity must be system allocated';
        END IF;
        allocation := nextval('cbms_user_code_sequence') - 1;
        prefix := allocation / 10000;
        NEW.user_code := chr(65 + (prefix / 26)::integer) || chr(65 + (prefix % 26)::integer) || lpad((allocation % 10000)::text, 4, '0');
    ELSIF TG_OP = 'UPDATE' THEN
        IF NEW.id IS DISTINCT FROM OLD.id OR NEW.user_code IS DISTINCT FROM OLD.user_code OR
           (OLD.state = 'Terminated' AND NEW.state IS DISTINCT FROM OLD.state) THEN
            RAISE EXCEPTION 'User identity is immutable';
        END IF;
        IF NEW.state IS DISTINCT FROM OLD.state THEN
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
        ELSIF NEW.version IS DISTINCT FROM OLD.version OR
              NEW.lifecycle_operation_id IS DISTINCT FROM OLD.lifecycle_operation_id OR
              NEW.lifecycle_actor IS DISTINCT FROM OLD.lifecycle_actor OR
              NEW.lifecycle_reason IS DISTINCT FROM OLD.lifecycle_reason OR
              NEW.lifecycle_at IS DISTINCT FROM OLD.lifecycle_at THEN
            RAISE EXCEPTION 'Account transition evidence is immutable';
        END IF;
    END IF;
    IF NEW.username IS NOT NULL AND EXISTS (SELECT 1 FROM reserved_usernames WHERE name = lower(NEW.username)) THEN
        RAISE EXCEPTION 'Reserved username';
    END IF;
    RETURN NEW;
END $$;
CREATE OR REPLACE FUNCTION cbms_designation_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_kind text; account_state text;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (NEW.id <> OLD.id OR NEW.context_kind <> OLD.context_kind OR NEW.business_id <> OLD.business_id OR NEW.version <> OLD.version + 1)) THEN
        RAISE EXCEPTION 'Designation requires governed replacement';
    END IF;
    expected_kind := CASE WHEN NEW.context_kind = 'customer' THEN 'organization' ELSE 'provider' END;
    SELECT state INTO account_state FROM user_masters WHERE id = NEW.account_id FOR UPDATE;
    IF account_state IS NULL OR (TG_OP = 'INSERT' AND account_state NOT IN ('Pending Verification','Active')) OR
       (TG_OP = 'UPDATE' AND account_state <> 'Active') OR
       NOT EXISTS (SELECT 1 FROM business_entities WHERE id = NEW.business_id AND kind = expected_kind) OR
       (NEW.context_kind = 'provider' AND NOT EXISTS (SELECT 1 FROM provider_account_bindings WHERE user_id = NEW.account_id AND provider_id = NEW.business_id)) OR
       (NEW.context_kind = 'customer' AND NOT EXISTS (SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.account_id AND organization_id = NEW.business_id)) THEN
        RAISE EXCEPTION 'Designation requires exact eligible binding';
    END IF;
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Account identity hardening cannot be rolled back to vulnerable constraints.');
    }
};
