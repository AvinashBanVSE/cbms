<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_purchased_addons', function (Blueprint $table): void {
            $table->uuid('replaces_addon_id')->nullable();
            $table->foreign('replaces_addon_id')->references('id')->on('commercial_purchased_addons')
                ->restrictOnDelete();
            $table->index('replaces_addon_id', 'commercial_purchased_addon_lineage_lookup');
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_purchased_addons ADD CONSTRAINT commercial_purchased_addon_lineage_shape CHECK (
    replaces_addon_id IS NULL OR replaces_addon_id <> id
);
CREATE UNIQUE INDEX commercial_purchased_addon_one_renewal_per_predecessor
    ON commercial_purchased_addons (replaces_addon_id)
    WHERE replaces_addon_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS commercial_purchased_addon_one_renewal_per_predecessor;
ALTER TABLE commercial_purchased_addons DROP CONSTRAINT IF EXISTS commercial_purchased_addon_lineage_shape;
SQL);
        Schema::table('commercial_purchased_addons', function (Blueprint $table): void {
            $table->dropForeign(['replaces_addon_id']);
            $table->dropIndex('commercial_purchased_addon_lineage_lookup');
            $table->dropColumn('replaces_addon_id');
        });
    }
};
