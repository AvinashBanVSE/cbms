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
        Schema::create('approval_policy_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_id');
            $table->unsignedBigInteger('version');
            $table->string('state', 20);
            $table->jsonb('identity_evidence');
            $table->jsonb('configuration_evidence');
            $table->jsonb('condition_evidence');
            $table->jsonb('stage_evidence');
            $table->jsonb('provenance');
            $table->timestampTz('recorded_at', 6);
            $table->unique(['policy_id', 'version'], 'approval_policy_revision_identity');
            $table->foreign('policy_id')->references('id')->on('approval_policies')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            INSERT INTO approval_policy_revisions
                (id, policy_id, version, state, identity_evidence, configuration_evidence,
                 condition_evidence, stage_evidence, provenance, recorded_at)
            SELECT gen_random_uuid(), p.id, p.version, p.state,
                jsonb_build_object('governing_entity', p.governing_entity,
                    'account_context', p.account_context, 'business_context', p.business_context,
                    'source', p.source, 'subject_reference', p.subject_reference,
                    'operation', p.operation, 'target_boundary', p.target_boundary),
                p.configuration,
                COALESCE((SELECT jsonb_agg(to_jsonb(c) - 'id' - 'policy_id')
                    FROM approval_policy_conditions c
                    WHERE c.policy_id = p.id AND c.policy_version = p.version), '[]'::jsonb),
                COALESCE((SELECT jsonb_agg(to_jsonb(s) - 'id' - 'policy_id')
                    FROM approval_policy_stages s
                    WHERE s.policy_id = p.id AND s.policy_version = p.version), '[]'::jsonb),
                p.provenance, p.created_at
            FROM approval_policies p
        SQL);

        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->char('request_fingerprint', 64)->nullable();
            $table->string('current_stage_key', 260)->nullable();
        });
        // Existing rows predate the corrective fingerprint contract. Their equivalent-request
        // relationship is intentionally unknown and is not reconstructed from incomplete evidence.
        DB::statement("CREATE UNIQUE INDEX approval_request_equivalent_active ON approval_requests (operation, request_fingerprint) WHERE state IN ('pending', 'approved')");

        Schema::table('approval_request_stages', function (Blueprint $table): void {
            $table->uuid('policy_id')->nullable();
            $table->unsignedBigInteger('policy_version')->nullable();
            $table->string('qualified_key', 260)->nullable();
            $table->string('mode', 30)->default('count');
            $table->string('reviewer_constraint', 40)->default('distinct_per_stage');
        });
        DB::statement("UPDATE approval_request_stages SET qualified_key = concat('legacy:', stage_key) WHERE qualified_key IS NULL");
        // A legacy request may carry an exact, structured frozen requirement. Preserve that
        // known policy-qualified identity; leave rows without that evidence explicitly unknown.
        DB::statement(<<<'SQL'
            UPDATE approval_request_stages s
            SET policy_id = (requirement->>'policy_id')::uuid,
                policy_version = (requirement->>'policy_version')::bigint,
                qualified_key = concat(requirement->>'policy_id', ':', requirement->>'policy_version', ':', s.stage_key)
            FROM approval_requests r,
                 jsonb_array_elements(COALESCE(r.frozen_requirements->'stages', '[]'::jsonb)) AS requirement
            WHERE s.request_id = r.id
              AND s.policy_id IS NULL
              AND requirement->>'key' = s.stage_key
              AND requirement->>'policy_id' ~ '^[0-9a-fA-F-]{36}$'
              AND requirement->>'policy_version' ~ '^[1-9][0-9]*$'
              AND (requirement->>'policy_version')::bigint > 0
              AND EXISTS (SELECT 1 FROM approval_policies p WHERE p.id = (requirement->>'policy_id')::uuid AND p.version = (requirement->>'policy_version')::bigint)
        SQL);
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT approval_request_stage_identity');
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT approval_request_stage_order');
        DB::statement('CREATE UNIQUE INDEX approval_request_qualified_stage_identity ON approval_request_stages (request_id, qualified_key)');
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_mode CHECK (mode IN ('single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count'))");
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_reviewer_constraint CHECK (reviewer_constraint IN ('distinct_per_stage', 'distinct_across_request', 'same_across_stages'))");

        Schema::create('approval_request_terminal_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->string('candidate_state', 20);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('evidence');
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
            $table->unique(['request_id', 'candidate_state', 'effective_at'], 'approval_terminal_event_identity');
        });
        DB::statement("ALTER TABLE approval_request_terminal_events ADD CONSTRAINT approval_terminal_event_state CHECK (candidate_state IN ('rejected', 'withdrawn', 'expired', 'invalidated', 'execution_failed'))");
        DB::statement("CREATE FUNCTION cbms_reject_approval_terminal_event_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Approval terminal evidence is immutable'; END \$\$");
        DB::statement('CREATE TRIGGER approval_terminal_event_immutable BEFORE UPDATE OR DELETE ON approval_request_terminal_events FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_terminal_event_mutation()');

        Schema::create('approval_execution_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->string('attempt_id', 150);
            $table->string('outcome', 30);
            $table->string('reference', 500);
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('committed_at', 6)->nullable();
            $table->timestampTz('recorded_at', 6);
            $table->jsonb('facts');
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
            $table->unique(['request_id', 'attempt_id', 'outcome', 'reference'], 'approval_execution_evidence_identity');
        });
        DB::statement("ALTER TABLE approval_execution_evidence ADD CONSTRAINT approval_execution_evidence_outcome CHECK (outcome IN ('uncertain', 'success', 'no_success', 'definitive_failure', 'unauthorized_mutation'))");
        DB::statement("CREATE FUNCTION cbms_reject_approval_execution_evidence_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Approval execution evidence is immutable'; END \$\$");
        DB::statement('CREATE TRIGGER approval_execution_evidence_immutable BEFORE UPDATE OR DELETE ON approval_execution_evidence FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_execution_evidence_mutation()');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_execution_evidence_mutation()');
        Schema::dropIfExists('approval_execution_evidence');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_terminal_event_mutation()');
        Schema::dropIfExists('approval_request_terminal_events');
        DB::statement('DROP INDEX IF EXISTS approval_request_qualified_stage_identity');
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT IF EXISTS approval_request_stage_mode');
        DB::statement('ALTER TABLE approval_request_stages DROP CONSTRAINT IF EXISTS approval_request_stage_reviewer_constraint');
        Schema::table('approval_request_stages', function (Blueprint $table): void {
            $table->dropColumn(['policy_id', 'policy_version', 'qualified_key', 'mode', 'reviewer_constraint']);
        });
        DB::statement('CREATE UNIQUE INDEX approval_request_stage_identity ON approval_request_stages (request_id, stage_key)');
        DB::statement('CREATE UNIQUE INDEX approval_request_stage_order ON approval_request_stages (request_id, ordinal)');
        DB::statement('DROP INDEX IF EXISTS approval_request_equivalent_active');
        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->dropColumn(['request_fingerprint', 'current_stage_key']);
        });
        Schema::dropIfExists('approval_policy_revisions');
    }
};
