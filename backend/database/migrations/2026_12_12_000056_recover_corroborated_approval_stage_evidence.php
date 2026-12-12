<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS approval_policy_stage_immutable ON approval_policy_stages');
        DB::statement('DROP TRIGGER IF EXISTS approval_request_stage_frozen_fields ON approval_request_stages');

        // 000055 on an already-upgraded database may have erased the policy-stage
        // constraint. Recover it only from consistent immutable request snapshots
        // bound to the exact policy version and stage; otherwise retain unknown.
        DB::statement(<<<'SQL'
            UPDATE approval_policy_stages s
            SET reviewer_constraint = evidence.reviewer_constraint
            FROM (
                SELECT p.policy_id, p.policy_version, p.stage_key, min(frozen.value->>'reviewer_constraint') AS reviewer_constraint
                FROM approval_policy_stages p
                JOIN approval_requests request ON TRUE
                CROSS JOIN LATERAL jsonb_array_elements(COALESCE(request.frozen_requirements->'stages', '[]'::jsonb)) AS frozen(value)
                WHERE frozen.value->>'key' = p.stage_key
                  AND frozen.value->>'policy_id' = p.policy_id::text
                  AND frozen.value->>'policy_version' = p.policy_version::text
                  AND frozen.value->>'reviewer_constraint' IN ('distinct_per_stage','distinct_across_request','same_across_stages')
                  AND EXISTS (SELECT 1 FROM approval_policy_revisions revision WHERE revision.policy_id = p.policy_id AND revision.version = p.policy_version)
                  AND NOT EXISTS (
                      SELECT 1 FROM approval_policy_revisions revision,
                           jsonb_array_elements(COALESCE(revision.stage_evidence, '[]'::jsonb)) AS historical(value)
                      WHERE revision.policy_id = p.policy_id AND revision.version = p.policy_version
                        AND historical.value->>'stage_key' = p.stage_key
                        AND historical.value ? 'reviewer_constraint'
                        AND historical.value->>'reviewer_constraint' <> frozen.value->>'reviewer_constraint'
                  )
                GROUP BY p.policy_id, p.policy_version, p.stage_key
                HAVING count(DISTINCT frozen.value->>'reviewer_constraint') = 1
            ) AS evidence
            WHERE evidence.policy_id = s.policy_id
              AND evidence.policy_version = s.policy_version
              AND evidence.stage_key = s.stage_key
              AND s.reviewer_constraint = 'unknown'
        SQL);

        // Recover request-stage facts only when request snapshot and immutable policy
        // revision identify the same policy version and stage. Leave all other fields unknown.
        DB::statement(<<<'SQL'
            UPDATE approval_request_stages s
            SET policy_id = revision.policy_id,
                policy_version = revision.version,
                qualified_key = concat(revision.policy_id, ':', revision.version, ':', s.stage_key),
                mode = CASE WHEN requirement.value->>'mode' IN ('single','multiple','parallel','sequential','one_of_two','all_eligible','count') THEN requirement.value->>'mode' ELSE 'unknown' END,
                reviewer_constraint = CASE WHEN requirement.value->>'reviewer_constraint' IN ('distinct_per_stage','distinct_across_request','same_across_stages') THEN requirement.value->>'reviewer_constraint' ELSE 'unknown' END
            FROM approval_requests request,
                 jsonb_array_elements(COALESCE(request.frozen_requirements->'stages', '[]'::jsonb)) AS requirement(value),
                 approval_policy_revisions revision,
                 jsonb_array_elements(COALESCE(revision.stage_evidence, '[]'::jsonb)) AS stage_evidence(value)
            WHERE s.request_id = request.id
              AND s.qualified_key LIKE 'legacy:%'
              AND requirement.value->>'key' = s.stage_key
              AND requirement.value->>'policy_id' ~* '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'
              AND requirement.value->>'policy_version' ~ '^[1-9][0-9]*$'
              AND revision.policy_id = (requirement.value->>'policy_id')::uuid
              AND revision.version = (requirement.value->>'policy_version')::bigint
              AND stage_evidence.value->>'stage_key' = s.stage_key
        SQL);

        DB::statement('CREATE TRIGGER approval_request_stage_frozen_fields BEFORE UPDATE ON approval_request_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_stage_freeze()');
        DB::statement('CREATE TRIGGER approval_policy_stage_immutable BEFORE UPDATE OR DELETE ON approval_policy_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
    }

    public function down(): void
    {
        throw new RuntimeException('Recovered approval evidence is forward-only and cannot be safely reversed.');
    }
};
