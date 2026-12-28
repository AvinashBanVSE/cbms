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
                ADD COLUMN session_delivery_claimed_at timestamptz,
                ADD COLUMN temporary_delivery_claimed_at timestamptz,
                ADD COLUMN totp_delivery_claimed_at timestamptz,
                ADD COLUMN email_otp_delivery_claimed_at timestamptz,
                ADD COLUMN setup_otp_delivery_claimed_at timestamptz;
            SQL);
    }

    public function down(): void
    {
        throw new LogicException('Protected owner delivery claims require an approved preservation procedure.');
    }
};
