<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_communication_contract_archived_parent_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE parent_state text;
BEGIN
    SELECT state INTO parent_state FROM communication_channel_catalogues
    WHERE id = NEW.catalogue_id FOR UPDATE;
    IF parent_state IS NULL OR parent_state = 'archived' THEN
        RAISE EXCEPTION 'Archived channel catalogue cannot receive or edit a contract version';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER communication_contract_archived_parent_guard
    BEFORE INSERT OR UPDATE ON communication_channel_contract_versions
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_contract_archived_parent_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (
        SELECT 1 FROM communication_channel_contract_versions contract
        JOIN communication_channel_catalogues catalogue ON catalogue.id = contract.catalogue_id
        WHERE catalogue.state = 'archived'
    ) THEN
        RAISE EXCEPTION 'Archived channel contract records prevent rollback of the parent-state guard';
    END IF;
END $$;

DROP TRIGGER IF EXISTS communication_contract_archived_parent_guard ON communication_channel_contract_versions;
DROP FUNCTION IF EXISTS cbms_communication_contract_archived_parent_guard();
SQL);
    }
};
