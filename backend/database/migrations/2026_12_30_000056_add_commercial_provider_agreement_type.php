<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('ALTER TABLE commercial_catalogues DROP CONSTRAINT commercial_catalogue_shape');
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_catalogues ADD CONSTRAINT commercial_catalogue_shape CHECK (
    record_type IN ('base_plan_family','product','price_book','commercial_policy','provider_agreement','module','entitlement','addon_type','capacity') AND
    state IN ('draft','active','inactive','archived') AND revision > 0 AND
    length(btrim(stable_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
)
SQL);
    }

    public function down(): void
    {
        if (DB::table('commercial_catalogues')->where('record_type', 'provider_agreement')->exists()) {
            throw new RuntimeException('Provider agreement catalogue history must be preserved before rollback.');
        }
        DB::unprepared('ALTER TABLE commercial_catalogues DROP CONSTRAINT commercial_catalogue_shape');
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_catalogues ADD CONSTRAINT commercial_catalogue_shape CHECK (
    record_type IN ('base_plan_family','product','price_book','commercial_policy','module','entitlement','addon_type','capacity') AND
    state IN ('draft','active','inactive','archived') AND revision > 0 AND
    length(btrim(stable_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
)
SQL);
    }
};
