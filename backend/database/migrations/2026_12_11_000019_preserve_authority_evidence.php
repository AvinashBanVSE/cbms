<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE authorization_scope_mappings ADD COLUMN excluded boolean NOT NULL DEFAULT false;
ALTER TABLE authorization_scope_mappings ADD CHECK (NOT excluded OR selector = 'Selected');

CREATE FUNCTION cbms_authorization_scope_grant_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Authorization evidence cannot be deleted';
    END IF;
    IF TG_OP = 'UPDATE' AND (
        OLD.ended_at IS NOT NULL OR NEW.ended_at IS NULL
        OR (to_jsonb(NEW) - 'ended_at') IS DISTINCT FROM (to_jsonb(OLD) - 'ended_at')
    ) THEN
        RAISE EXCEPTION 'Authorization evidence can only be ended';
    END IF;

    -- The evaluator locks the same account before it reads the full affected scope.
    PERFORM id FROM user_masters WHERE id = NEW.account_id FOR UPDATE;
    IF TG_OP = 'INSERT' AND NEW.ended_at IS NOT NULL THEN
        RAISE EXCEPTION 'New authority evidence must be current';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER authorization_scope_history
    BEFORE INSERT OR UPDATE OR DELETE ON authorization_scope_mappings
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_scope_grant_guard();
CREATE TRIGGER authorization_direct_grant_history
    BEFORE INSERT OR UPDATE OR DELETE ON authorization_direct_grants
    FOR EACH ROW EXECUTE FUNCTION cbms_authorization_scope_grant_guard();
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Authorization evidence requires governed recovery.');
    }
};
