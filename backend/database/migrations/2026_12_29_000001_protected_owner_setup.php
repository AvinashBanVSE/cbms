<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE installation_owner_setups (
                id uuid PRIMARY KEY,
                target_id uuid NOT NULL,
                secret_id uuid NOT NULL UNIQUE REFERENCES deployment_secrets(id),
                generation bigint NOT NULL CHECK (generation > 0),
                account_id uuid NOT NULL,
                fingerprint char(64) NOT NULL CHECK (fingerprint ~ '^[0-9a-f]{64}$'),
                mode text NOT NULL CHECK (mode IN ('temporary_password','delivered_otp','both_required')),
                session_verifier char(64),
                expires_at timestamptz NOT NULL,
                temporary_verifier char(64),
                temporary_expires_at timestamptz,
                temporary_verified_at timestamptz,
                email_verified_at timestamptz,
                otp_verified_at timestamptz,
                password_ciphertext text,
                password_established_at timestamptz,
                seed_verifier char(64),
                seed_ciphertext text,
                verified_step bigint,
                totp_enrolled_at timestamptz,
                failures integer NOT NULL DEFAULT 0 CHECK (failures BETWEEN 0 AND 5),
                created_at timestamptz NOT NULL,
                closed_at timestamptz,
                consumed_at timestamptz,
                UNIQUE(target_id,generation),
                CHECK (expires_at > created_at),
                CHECK (consumed_at IS NULL OR closed_at IS NOT NULL),
                CHECK (closed_at IS NULL OR (session_verifier IS NULL AND temporary_verifier IS NULL
                    AND seed_verifier IS NULL AND seed_ciphertext IS NULL AND password_ciphertext IS NULL))
            );
            CREATE UNIQUE INDEX installation_one_open_setup ON installation_owner_setups(target_id) WHERE closed_at IS NULL;
            CREATE TABLE installation_otp_channels (
                user_id uuid NOT NULL,
                purpose varchar(80) NOT NULL,
                resends integer NOT NULL DEFAULT 0 CHECK (resends BETWEEN 0 AND 3),
                blocked_until timestamptz,
                last_issued_at timestamptz,
                PRIMARY KEY(user_id,purpose)
            );
            CREATE TABLE installation_otp_issues (
                id uuid PRIMARY KEY,
                user_id uuid NOT NULL,
                purpose varchar(80) NOT NULL,
                verifier char(64) NOT NULL,
                expires_at timestamptz NOT NULL,
                created_at timestamptz NOT NULL,
                wrong_attempts integer NOT NULL DEFAULT 0 CHECK (wrong_attempts BETWEEN 0 AND 5),
                consumed_at timestamptz,
                FOREIGN KEY(user_id,purpose) REFERENCES installation_otp_channels(user_id,purpose)
            );
            CREATE UNIQUE INDEX installation_one_live_otp ON installation_otp_issues(user_id,purpose) WHERE consumed_at IS NULL;
            REVOKE ALL ON installation_owner_setups, installation_otp_channels, installation_otp_issues FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        throw new LogicException('Protected setup history requires an approved preservation procedure.');
    }
};
