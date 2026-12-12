<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE sensitive_clearance_history ALTER COLUMN actor_id DROP NOT NULL;
ALTER TABLE sensitive_clearance_history ADD CHECK (
    actor_id IS NOT NULL OR (
        event IN ('Expired', 'Terminated') AND
        COALESCE(snapshot->'system_cause'->>'identity', '') <> '' AND
        COALESCE(snapshot->'system_cause'->>'version', '') <> ''
    )
);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance dependency evidence must be preserved.');
    }
};
