<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE administrative_designation_history (
    designation_id uuid NOT NULL REFERENCES administrative_designations(id),
    version bigint NOT NULL CHECK (version > 1),
    previous_account_id uuid NOT NULL REFERENCES user_masters(id),
    successor_account_id uuid NOT NULL REFERENCES user_masters(id),
    actor_id uuid NOT NULL REFERENCES user_masters(id),
    actor_context_id uuid NOT NULL,
    reason varchar(500) NOT NULL CHECK (length(btrim(reason)) > 0),
    recorded_at timestamptz(6) NOT NULL,
    PRIMARY KEY (designation_id, version),
    CHECK (previous_account_id <> successor_account_id)
);
ALTER TABLE administrative_designation_history ENABLE ROW LEVEL SECURITY;
CREATE TRIGGER designation_history_immutable BEFORE UPDATE OR DELETE ON administrative_designation_history
    FOR EACH ROW EXECUTE FUNCTION cbms_account_history_preserved();
CREATE FUNCTION cbms_designation_replacement_history_required() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM administrative_designation_history
        WHERE designation_id = NEW.id AND version = NEW.version
            AND previous_account_id = OLD.account_id AND successor_account_id = NEW.account_id
    ) THEN
        RAISE EXCEPTION 'Designation replacement requires exact retained history';
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER designation_replacement_history_required
    AFTER UPDATE ON administrative_designations DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION cbms_designation_replacement_history_required();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Designation replacement history must not be discarded.');
    }
};
