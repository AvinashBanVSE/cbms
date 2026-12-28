<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE installation_owner_setups
                ADD COLUMN session_ciphertext text,
                ADD COLUMN session_delivery_reference varchar(150),
                ADD COLUMN session_delivered_at timestamptz,
                ADD COLUMN temporary_ciphertext text,
                ADD COLUMN temporary_delivery_reference varchar(150),
                ADD COLUMN temporary_delivered_at timestamptz,
                ADD COLUMN totp_delivery_reference varchar(150),
                ADD COLUMN totp_delivered_at timestamptz;

            ALTER TABLE installation_owner_setups
                ADD CONSTRAINT installation_owner_delivery_reference_shape CHECK (
                    (session_delivery_reference IS NULL OR session_delivery_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
                    AND (temporary_delivery_reference IS NULL OR temporary_delivery_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
                    AND (totp_delivery_reference IS NULL OR totp_delivery_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
                );

            CREATE UNIQUE INDEX installation_owner_session_delivery_reference
                ON installation_owner_setups(session_delivery_reference)
                WHERE session_delivery_reference IS NOT NULL;
            CREATE UNIQUE INDEX installation_owner_temporary_delivery_reference
                ON installation_owner_setups(temporary_delivery_reference)
                WHERE temporary_delivery_reference IS NOT NULL;
            CREATE UNIQUE INDEX installation_owner_totp_delivery_reference
                ON installation_owner_setups(totp_delivery_reference)
                WHERE totp_delivery_reference IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        throw new LogicException('Protected owner delivery recovery requires an approved preservation procedure.');
    }
};
