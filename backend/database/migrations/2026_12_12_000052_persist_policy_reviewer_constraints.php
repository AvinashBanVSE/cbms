<?php

declare(strict_types=1);

use IlluminateDatabaseMigrationsMigration;
use IlluminateDatabaseSchemaBlueprint;
use IlluminateSupportFacadesDB;
use IlluminateSupportFacadesSchema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_policy_stages', function (Blueprint $table): void {
            $table->string('reviewer_constraint', 40)->default('distinct_per_stage');
        });
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_policy_stage_reviewer_constraint CHECK (reviewer_constraint IN ('distinct_per_stage', 'distinct_across_request', 'same_across_stages'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT IF EXISTS approval_policy_stage_reviewer_constraint');
        Schema::table('approval_policy_stages', function (Blueprint $table): void {
            $table->dropColumn('reviewer_constraint');
        });
    }
};
