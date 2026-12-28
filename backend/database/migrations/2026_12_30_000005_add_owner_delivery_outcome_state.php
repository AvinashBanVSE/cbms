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
                ADD COLUMN session_delivery_state varchar(20),
                ADD COLUMN temporary_delivery_state varchar(20),
                ADD COLUMN totp_delivery_state varchar(20),
                ADD COLUMN email_otp_delivery_state varchar(20),
                ADD COLUMN setup_otp_delivery_state varchar(20);

            UPDATE installation_owner_setups SET
                session_delivery_state = CASE WHEN session_delivered_at IS NOT NULL THEN 'delivered'
                    WHEN session_delivery_claimed_at IS NOT NULL THEN 'claimed' ELSE 'pending' END,
                temporary_delivery_state = CASE WHEN temporary_delivered_at IS NOT NULL THEN 'delivered'
                    WHEN temporary_delivery_claimed_at IS NOT NULL THEN 'claimed' ELSE 'pending' END,
                totp_delivery_state = CASE WHEN totp_delivered_at IS NOT NULL THEN 'delivered'
                    WHEN totp_delivery_claimed_at IS NOT NULL THEN 'claimed' ELSE 'pending' END,
                email_otp_delivery_state = CASE WHEN email_otp_delivered_at IS NOT NULL THEN 'delivered'
                    WHEN email_otp_delivery_claimed_at IS NOT NULL THEN 'claimed' ELSE 'pending' END,
                setup_otp_delivery_state = CASE WHEN setup_otp_delivered_at IS NOT NULL THEN 'delivered'
                    WHEN setup_otp_delivery_claimed_at IS NOT NULL THEN 'claimed' ELSE 'pending' END;

            ALTER TABLE installation_owner_setups
                ADD CONSTRAINT installation_owner_delivery_state_shape CHECK (
                    session_delivery_state IN ('pending', 'claimed', 'delivered', 'uncertain')
                    AND temporary_delivery_state IN ('pending', 'claimed', 'delivered', 'uncertain')
                    AND totp_delivery_state IN ('pending', 'claimed', 'delivered', 'uncertain')
                    AND email_otp_delivery_state IN ('pending', 'claimed', 'delivered', 'uncertain')
                    AND setup_otp_delivery_state IN ('pending', 'claimed', 'delivered', 'uncertain')
                );
            SQL);
    }

    public function down(): void
    {
        throw new LogicException('Protected owner delivery outcomes require an approved preservation procedure.');
    }
};
