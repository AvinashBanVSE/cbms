<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE execution_attempts ADD CONSTRAINT execution_attempt_audit_identity UNIQUE (id, owner, context_key)');
        DB::statement('ALTER TABLE execution_attempts ADD CONSTRAINT execution_attempt_event_identity UNIQUE (id, owner)');
        DB::statement('ALTER TABLE mandatory_audit ADD CONSTRAINT audit_exact_attempt FOREIGN KEY (attempt_id, owner, context_key) REFERENCES execution_attempts (id, owner, context_key) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE durable_outbox ADD CONSTRAINT outbox_exact_owner FOREIGN KEY (attempt_id, owner) REFERENCES execution_attempts (id, owner) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE durable_outbox DROP CONSTRAINT outbox_exact_owner');
        DB::statement('ALTER TABLE mandatory_audit DROP CONSTRAINT audit_exact_attempt');
        DB::statement('ALTER TABLE execution_attempts DROP CONSTRAINT execution_attempt_event_identity');
        DB::statement('ALTER TABLE execution_attempts DROP CONSTRAINT execution_attempt_audit_identity');
    }
};
