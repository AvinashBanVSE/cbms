<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE restricted_security_flows
    ADD COLUMN recovery_channel varchar(12) CHECK (recovery_channel IN ('email', 'sms', 'whatsapp')),
    ADD COLUMN recovery_destination_verifier char(64);

-- Older recovery proofs did not bind the verified destination.
UPDATE restricted_security_flows SET ended_at = clock_timestamp(), secret_verifier = repeat('0', 64)
    WHERE purpose = 'credential-recovery' AND mode = 'self-password' AND ended_at IS NULL;
UPDATE otp_issues SET consumed_at = clock_timestamp(), verifier = repeat('0', 64)
    WHERE purpose = 'credential-recovery' AND consumed_at IS NULL;

ALTER TABLE restricted_security_flows ADD CONSTRAINT recovery_destination_shape CHECK (
    (purpose = 'credential-recovery' AND mode IS NOT DISTINCT FROM 'self-password'
        AND ((ended_at IS NULL AND recovery_channel IS NOT NULL AND recovery_destination_verifier IS NOT NULL)
             OR (ended_at IS NOT NULL AND recovery_destination_verifier IS NULL)))
    OR ((purpose <> 'credential-recovery' OR mode IS DISTINCT FROM 'self-password')
        AND recovery_channel IS NULL AND recovery_destination_verifier IS NULL)
);
CREATE FUNCTION cbms_erase_closed_recovery_destination() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.recovery_destination_verifier := NULL;
    RETURN NEW;
END $$;
CREATE TRIGGER erase_closed_recovery_destination BEFORE UPDATE OF ended_at ON restricted_security_flows
    FOR EACH ROW WHEN (OLD.ended_at IS NULL AND NEW.ended_at IS NOT NULL)
    EXECUTE FUNCTION cbms_erase_closed_recovery_destination();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Closed credential recovery proofs must not be revived.');
    }
};
