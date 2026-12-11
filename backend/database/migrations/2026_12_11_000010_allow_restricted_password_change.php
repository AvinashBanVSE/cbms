<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE restricted_security_flows DROP CONSTRAINT restricted_proof_shape;
ALTER TABLE restricted_security_flows ADD CONSTRAINT restricted_proof_shape CHECK (
    credential_generation > 0 AND failures BETWEEN 0 AND 5 AND created_at < expires_at AND
    context_kind IN ('main', 'provider', 'customer') AND
    ((purpose = 'initial-setup' AND mode IS NOT NULL AND mode IN ('otp', 'temporary', 'both'))
        OR (purpose IN ('mfa-enrollment', 'password-change') AND mode IS NULL))
);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Proof and session history must not be discarded.');
    }
};
