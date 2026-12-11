<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_authorization_lock_identity(identity_kind text, identity_id uuid) RETURNS void
LANGUAGE sql AS $$
    SELECT pg_advisory_xact_lock(hashtextextended('authorization:' || identity_kind || ':' || identity_id::text, 0))
$$;
CREATE FUNCTION cbms_authorization_ordinary_identity_lock() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_TABLE_NAME = 'authorization_roles' THEN
        PERFORM cbms_authorization_lock_identity('role', NEW.id);
    ELSE
        PERFORM cbms_authorization_lock_identity('assignment', NEW.id);
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_identity_lock BEFORE INSERT ON authorization_roles
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_ordinary_identity_lock();
CREATE TRIGGER authorization_identity_lock BEFORE INSERT ON authorization_role_assignments
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_ordinary_identity_lock();

CREATE OR REPLACE FUNCTION cbms_authorization_no_root_collision() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM cbms_authorization_lock_identity('role', NEW.role_id);
    PERFORM cbms_authorization_lock_identity('assignment', NEW.assignment_id);
    IF EXISTS (SELECT FROM authorization_roles WHERE id = NEW.role_id)
       OR EXISTS (SELECT FROM authorization_role_assignments WHERE id = NEW.assignment_id) THEN
        RAISE EXCEPTION 'Protected identity collides with ordinary governance';
    END IF;
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Authorization history must not be discarded.');
    }
};
