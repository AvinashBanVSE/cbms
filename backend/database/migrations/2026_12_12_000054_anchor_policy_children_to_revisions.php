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
        DB::statement('ALTER TABLE approval_policy_conditions ADD CONSTRAINT approval_condition_policy_revision FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policy_revisions (policy_id, version) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_stage_policy_revision FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policy_revisions (policy_id, version) ON DELETE RESTRICT');
        DB::statement("CREATE FUNCTION cbms_reject_approval_policy_record_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Approval policy history is immutable'; END \$\$");
        DB::statement('CREATE TRIGGER approval_policy_revision_immutable BEFORE UPDATE OR DELETE ON approval_policy_revisions FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
        DB::statement('CREATE TRIGGER approval_policy_condition_immutable BEFORE UPDATE OR DELETE ON approval_policy_conditions FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
        DB::statement('CREATE TRIGGER approval_policy_stage_immutable BEFORE UPDATE OR DELETE ON approval_policy_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
        DB::statement('CREATE TRIGGER approval_policy_history_immutable BEFORE UPDATE OR DELETE ON approval_policy_history FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS approval_policy_history_immutable ON approval_policy_history');
        DB::statement('DROP TRIGGER IF EXISTS approval_policy_stage_immutable ON approval_policy_stages');
        DB::statement('DROP TRIGGER IF EXISTS approval_policy_condition_immutable ON approval_policy_conditions');
        DB::statement('DROP TRIGGER IF EXISTS approval_policy_revision_immutable ON approval_policy_revisions');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_policy_record_mutation()');
        DB::statement('ALTER TABLE approval_policy_conditions DROP CONSTRAINT approval_condition_policy_revision');
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT approval_stage_policy_revision');
        DB::statement('ALTER TABLE approval_policy_conditions ADD CONSTRAINT approval_condition_policy_version FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policies (id, version) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_stage_policy_version FOREIGN KEY (policy_id, policy_version) REFERENCES approval_policies (id, version) ON DELETE RESTRICT');
    }
};
