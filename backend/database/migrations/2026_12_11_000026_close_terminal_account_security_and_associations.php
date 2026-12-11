<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_unit_association_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE parent uuid; account_state text;
BEGIN
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (
        NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.unit_id IS DISTINCT FROM OLD.unit_id OR
        NEW.id IS DISTINCT FROM OLD.id OR NEW.created_at IS DISTINCT FROM OLD.created_at OR
        OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL
    )) THEN
        RAISE EXCEPTION 'Association identity and history are preserved';
    END IF;
    SELECT parent_organization_id INTO parent FROM business_entities
        WHERE id = NEW.unit_id AND kind IN ('distributor','shop');
    SELECT state INTO account_state FROM user_masters WHERE id = NEW.user_id FOR UPDATE;
    IF parent IS NULL OR (account_state = 'Terminated' AND TG_OP = 'INSERT') OR NOT EXISTS (
        SELECT 1 FROM customer_account_bindings WHERE user_id = NEW.user_id AND organization_id = parent
    ) THEN
        RAISE EXCEPTION 'Association requires exact parent Customer account';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION cbms_terminate_account_security() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    UPDATE credential_identities SET password_hash = NULL, established_at = NULL, generation = generation + 1
        WHERE user_id = NEW.id;
    DELETE FROM totp_authenticators WHERE user_id = NEW.id;
    UPDATE user_business_associations SET ended_at = GREATEST(NEW.lifecycle_at, created_at)
        WHERE user_id = NEW.id AND ended_at IS NULL;
    RETURN NULL;
END $$;

CREATE TRIGGER terminate_account_security AFTER UPDATE OF state ON user_masters
    FOR EACH ROW WHEN (OLD.state IS DISTINCT FROM NEW.state AND NEW.state = 'Terminated')
    EXECUTE FUNCTION cbms_terminate_account_security();

-- Reconcile terminal rows created before the credential and association effects were installed.
UPDATE credential_identities AS credential
SET password_hash = NULL, established_at = NULL, generation = generation + 1
FROM user_masters AS account
WHERE credential.user_id = account.id AND account.state = 'Terminated' AND credential.password_hash IS NOT NULL;

DELETE FROM totp_authenticators AS authenticator USING user_masters AS account
WHERE authenticator.user_id = account.id AND account.state = 'Terminated';

UPDATE user_business_associations AS association
SET ended_at = GREATEST(account.lifecycle_at, association.created_at)
FROM user_masters AS account
WHERE association.user_id = account.id AND account.state = 'Terminated' AND association.ended_at IS NULL;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Account termination and its security effects must remain irreversible.');
    }
};
