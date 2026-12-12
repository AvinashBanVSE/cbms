<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE approval_policy_conditions DROP CONSTRAINT approval_condition_policy_version');
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT approval_stage_policy_version');
        DB::statement("ALTER TABLE approval_policy_conditions ADD CONSTRAINT approval_condition_policy_revision FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policy_revisions (policy_id, version) ON DELETE RESTRICT");
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_stage_policy_revision FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policy_revisions (policy_id, version) ON DELETE RESTRICT");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE approval_policy_conditions DROP CONSTRAINT approval_condition_policy_revision');
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT approval_stage_policy_revision');
        DB::statement("ALTER TABLE approval_policy_conditions ADD CONSTRAINT approval_condition_policy_version FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policies (id, version) ON DELETE RESTRICT");
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_stage_policy_version FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policies (id, version) ON DELETE RESTRICT");
    }
};
