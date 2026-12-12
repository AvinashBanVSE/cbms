<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_enforce_clearance_end_time() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.state IN ('Active', 'Suspended') AND (
        (NEW.state = 'Expired' AND (OLD.ends_at IS NULL OR OLD.ends_at > clock_timestamp())) OR
        (NEW.state <> 'Expired' AND OLD.ends_at IS NOT NULL AND OLD.ends_at <= clock_timestamp())
    ) THEN
        RAISE EXCEPTION 'Clearance transition conflicts with authoritative end time';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER clearance_grant_end_time BEFORE UPDATE ON sensitive_clearance_grants
    FOR EACH ROW EXECUTE FUNCTION cbms_enforce_clearance_end_time();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance expiry integrity must be preserved.');
    }
};
