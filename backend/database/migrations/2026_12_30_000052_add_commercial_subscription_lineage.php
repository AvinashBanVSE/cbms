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
        Schema::table('commercial_subscriptions', function (Blueprint $table): void {
            $table->uuid('replaces_subscription_id')->nullable();
            $table->foreign('replaces_subscription_id')->references('id')->on('commercial_subscriptions')
                ->restrictOnDelete();
            $table->index('replaces_subscription_id', 'commercial_subscription_lineage_lookup');
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_subscriptions ADD CONSTRAINT commercial_subscription_lineage_shape CHECK (
    replaces_subscription_id IS NULL OR replaces_subscription_id <> id
);
DROP INDEX IF EXISTS commercial_subscription_one_open_base;
CREATE UNIQUE INDEX commercial_subscription_one_open_base
    ON commercial_subscriptions (family, subject_reference)
    WHERE state IN ('pending_activation','trial','active','grace_period','suspended')
        AND replaces_subscription_id IS NULL;
CREATE UNIQUE INDEX commercial_subscription_one_renewal_per_predecessor
    ON commercial_subscriptions (replaces_subscription_id)
    WHERE replaces_subscription_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS commercial_subscription_one_renewal_per_predecessor;
DROP INDEX IF EXISTS commercial_subscription_one_open_base;
CREATE UNIQUE INDEX commercial_subscription_one_open_base
    ON commercial_subscriptions (family, subject_reference)
    WHERE state IN ('pending_activation','trial','active','grace_period','suspended');
ALTER TABLE commercial_subscriptions DROP CONSTRAINT IF EXISTS commercial_subscription_lineage_shape;
SQL);
        Schema::table('commercial_subscriptions', function (Blueprint $table): void {
            $table->dropForeign(['replaces_subscription_id']);
            $table->dropIndex('commercial_subscription_lineage_lookup');
            $table->dropColumn('replaces_subscription_id');
        });
    }
};
