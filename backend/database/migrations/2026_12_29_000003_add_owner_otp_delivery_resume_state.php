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
                ADD COLUMN email_otp_ciphertext text,
                ADD COLUMN email_otp_delivery_reference varchar(150),
                ADD COLUMN email_otp_delivered_at timestamptz,
                ADD COLUMN setup_otp_ciphertext text,
                ADD COLUMN setup_otp_delivery_reference varchar(150),
                ADD COLUMN setup_otp_delivered_at timestamptz;

            ALTER TABLE installation_owner_setups
                ADD CONSTRAINT installation_owner_otp_delivery_reference_shape CHECK (
                    (email_otp_delivery_reference IS NULL OR email_otp_delivery_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
                    AND (setup_otp_delivery_reference IS NULL OR setup_otp_delivery_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
                );

            CREATE UNIQUE INDEX installation_owner_email_otp_delivery_reference
                ON installation_owner_setups(email_otp_delivery_reference)
                WHERE email_otp_delivery_reference IS NOT NULL;
            CREATE UNIQUE INDEX installation_owner_setup_otp_delivery_reference
                ON installation_owner_setups(setup_otp_delivery_reference)
                WHERE setup_otp_delivery_reference IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        throw new LogicException('Protected owner OTP delivery recovery requires an approved preservation procedure.');
    }
};
