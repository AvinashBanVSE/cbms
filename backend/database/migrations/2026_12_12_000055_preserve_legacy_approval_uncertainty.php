<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 000051-000054 are published immutable artifacts. Legacy rows created before
        // their evidence contract cannot be made authoritative by a default value.
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT IF EXISTS approval_policy_stage_mode');
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_policy_stage_mode CHECK (mode IN ('single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count', 'unknown'))");
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT IF EXISTS approval_policy_stage_reviewer_constraint');
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_policy_stage_reviewer_constraint CHECK (reviewer_constraint IN ('distinct_per_stage', 'distinct_across_request', 'same_across_stages', 'unknown'))");
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT IF EXISTS approval_request_stage_mode');
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_mode CHECK (mode IN ('single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count', 'unknown'))");
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT IF EXISTS approval_request_stage_reviewer_constraint');
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_reviewer_constraint CHECK (reviewer_constraint IN ('distinct_per_stage', 'distinct_across_request', 'same_across_stages', 'unknown'))");

        DB::statement('DROP TRIGGER IF EXISTS approval_policy_stage_immutable ON approval_policy_stages');
        DB::statement('DROP TRIGGER IF EXISTS approval_request_stage_frozen_fields ON approval_request_stages');
        DB::statement("UPDATE approval_policy_stages SET reviewer_constraint = 'unknown' WHERE reviewer_constraint = 'distinct_per_stage'");
        // Recover only structured, internally corroborated facts. Every other legacy
        // field remains explicit unknown rather than inheriting a migration default.
        DB::statement(<<<'SQL'
            UPDATE approval_request_stages s
            SET policy_id = (requirement->>'policy_id')::uuid,
                policy_version = (requirement->>'policy_version')::bigint,
                qualified_key = concat(requirement->>'policy_id', ':', requirement->>'policy_version', ':', s.stage_key),
                mode = CASE WHEN requirement->>'mode' IN ('single','multiple','parallel','sequential','one_of_two','all_eligible','count') THEN requirement->>'mode' ELSE 'unknown' END,
                reviewer_constraint = CASE WHEN requirement->>'reviewer_constraint' IN ('distinct_per_stage','distinct_across_request','same_across_stages') THEN requirement->>'reviewer_constraint' ELSE 'unknown' END
            FROM approval_requests r,
                 jsonb_array_elements(COALESCE(r.frozen_requirements->'stages', '[]'::jsonb)) AS requirement
            WHERE s.request_id = r.id
              AND s.qualified_key LIKE 'legacy:%'
              AND requirement->>'key' = s.stage_key
              AND requirement->>'policy_id' ~ '^[0-9a-fA-F-]{36}$'
              AND requirement->>'policy_version' ~ '^[1-9][0-9]*$'
              AND EXISTS (SELECT 1 FROM approval_policies p WHERE p.id = (requirement->>'policy_id')::uuid AND p.version = (requirement->>'policy_version')::bigint)
        SQL);
        DB::statement("UPDATE approval_request_stages SET mode = 'unknown', reviewer_constraint = 'unknown', policy_id = NULL, policy_version = NULL WHERE qualified_key LIKE 'legacy:%'");
        DB::statement('CREATE TRIGGER approval_request_stage_frozen_fields BEFORE UPDATE ON approval_request_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_stage_freeze()');
        DB::statement('CREATE TRIGGER approval_policy_stage_immutable BEFORE UPDATE OR DELETE ON approval_policy_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
    }

    public function down(): void
    {
        // Unknown legacy evidence is intentionally not converted back into a claimed value.
        DB::statement("UPDATE approval_policy_stages SET reviewer_constraint = 'distinct_per_stage' WHERE reviewer_constraint = 'unknown'");
        DB::statement("UPDATE approval_request_stages SET mode = 'count', reviewer_constraint = 'distinct_per_stage' WHERE mode = 'unknown' OR reviewer_constraint = 'unknown'");
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT IF EXISTS approval_policy_stage_mode');
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_policy_stage_mode CHECK (mode IN ('single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count'))");
        DB::statement('ALTER TABLE approval_policy_stages DROP CONSTRAINT IF EXISTS approval_policy_stage_reviewer_constraint');
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_policy_stage_reviewer_constraint CHECK (reviewer_constraint IN ('distinct_per_stage', 'distinct_across_request', 'same_across_stages'))");
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT IF EXISTS approval_request_stage_mode');
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_mode CHECK (mode IN ('single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count'))");
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT IF EXISTS approval_request_stage_reviewer_constraint');
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_reviewer_constraint CHECK (reviewer_constraint IN ('distinct_per_stage', 'distinct_across_request', 'same_across_stages'))");
    }
};
