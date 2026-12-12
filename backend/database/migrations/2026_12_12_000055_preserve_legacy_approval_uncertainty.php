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
        // Policy-stage constraints are current versioned configuration, not missing
        // historical request metadata. Preserve their authored values.
        // Recover request facts only when the frozen request and immutable policy
        // revision independently identify the same stage. Unavailable fields stay unknown.
        DB::statement(<<<'SQL'
            UPDATE approval_request_stages s
            SET policy_id = revision.policy_id,
                policy_version = revision.version,
                qualified_key = concat(revision.policy_id, ':', revision.version, ':', s.stage_key),
                mode = CASE WHEN requirement.value->>'mode' IN ('single','multiple','parallel','sequential','one_of_two','all_eligible','count') THEN requirement.value->>'mode' ELSE 'unknown' END,
                reviewer_constraint = CASE WHEN requirement.value->>'reviewer_constraint' IN ('distinct_per_stage','distinct_across_request','same_across_stages') THEN requirement.value->>'reviewer_constraint' ELSE 'unknown' END
            FROM approval_requests r,
                 jsonb_array_elements(COALESCE(r.frozen_requirements->'stages', '[]'::jsonb)) AS requirement(value),
                 approval_policy_revisions revision,
                 jsonb_array_elements(COALESCE(revision.stage_evidence, '[]'::jsonb)) AS stage_evidence(value)
            WHERE s.request_id = r.id
              AND s.qualified_key LIKE 'legacy:%'
              AND requirement.value->>'key' = s.stage_key
              AND requirement.value->>'policy_id' ~* '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'
              AND requirement.value->>'policy_version' ~ '^[1-9][0-9]*$'
              AND revision.policy_id = (requirement.value->>'policy_id')::uuid
              AND revision.version = (requirement.value->>'policy_version')::bigint
              AND stage_evidence.value->>'stage_key' = s.stage_key
        SQL);
        DB::statement("UPDATE approval_request_stages SET mode = 'unknown', reviewer_constraint = 'unknown' WHERE qualified_key LIKE 'legacy:%'");
        DB::statement('CREATE TRIGGER approval_request_stage_frozen_fields BEFORE UPDATE ON approval_request_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_stage_freeze()');
        DB::statement('CREATE TRIGGER approval_policy_stage_immutable BEFORE UPDATE OR DELETE ON approval_policy_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
    }

    public function down(): void
    {
        throw new RuntimeException('Approval evidence uncertainty is forward-only and cannot be safely reversed.');
    }
};
