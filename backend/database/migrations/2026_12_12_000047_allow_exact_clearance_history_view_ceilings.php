<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE clearance_management_ceilings DROP CONSTRAINT clearance_ceiling_shape;
ALTER TABLE clearance_management_ceilings ADD CONSTRAINT clearance_ceiling_shape CHECK (
    operation_key IN ('clearances.grant','clearances.modify','clearances.expand','clearances.suspend',
        'clearances.restore','clearances.revoke','clearances.review','clearances.view') AND
    jsonb_typeof(boundary) = 'object' AND length(btrim(reason)) > 0
);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance ceiling authority evidence must be preserved.');
    }
};
