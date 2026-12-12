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
        Schema::create('approval_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('governing_entity', 150);
            $table->string('account_context', 150);
            $table->string('business_context', 150);
            $table->string('source', 20);
            $table->string('subject_reference', 150)->nullable();
            $table->string('operation', 150);
            $table->jsonb('target_boundary');
            $table->jsonb('configuration');
            $table->unsignedBigInteger('version');
            $table->string('state', 20);
            $table->string('creator_reference', 150);
            $table->jsonb('provenance');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['id', 'version'], 'approval_policy_version_identity');
        });
        DB::statement("ALTER TABLE approval_policies ADD CONSTRAINT approval_policy_source CHECK (source IN ('user', 'role', 'business', 'inherited'))");
        DB::statement("ALTER TABLE approval_policies ADD CONSTRAINT approval_policy_state CHECK (state IN ('active', 'inactive', 'archived'))");
        DB::statement('ALTER TABLE approval_policies ADD CONSTRAINT approval_policy_version CHECK (version > 0)');

        Schema::create('approval_policy_conditions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_id');
            $table->unsignedBigInteger('policy_version');
            $table->string('condition_key', 150);
            $table->string('value_type', 20);
            $table->string('comparison', 20);
            $table->jsonb('expected_value');
            $table->string('joiner', 5);
            $table->foreign(['policy_id', 'policy_version'], 'approval_condition_policy_version')
                ->references(['id', 'version'])->on('approval_policies')->restrictOnDelete();
            $table->unique(['policy_id', 'policy_version', 'condition_key'], 'approval_condition_identity');
        });
        DB::statement("ALTER TABLE approval_policy_conditions ADD CONSTRAINT approval_condition_joiner CHECK (joiner IN ('AND', 'OR'))");

        Schema::create('approval_policy_stages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_id');
            $table->unsignedBigInteger('policy_version');
            $table->string('stage_key', 100);
            $table->unsignedInteger('ordinal');
            $table->unsignedInteger('required_count');
            $table->string('mode', 30);
            $table->jsonb('reviewer_selectors');
            $table->foreign(['policy_id', 'policy_version'], 'approval_stage_policy_version')
                ->references(['id', 'version'])->on('approval_policies')->restrictOnDelete();
            $table->unique(['policy_id', 'policy_version', 'stage_key'], 'approval_stage_identity');
            $table->unique(['policy_id', 'policy_version', 'ordinal'], 'approval_stage_order');
        });
        DB::statement("ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_stage_mode CHECK (mode IN ('single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count'))");
        DB::statement('ALTER TABLE approval_policy_stages ADD CONSTRAINT approval_stage_count CHECK (required_count > 0)');

        Schema::create('approval_policy_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_id');
            $table->unsignedBigInteger('version');
            $table->string('action', 40);
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('facts');
            $table->timestampTz('effective_at', 6);
            $table->foreign('policy_id')->references('id')->on('approval_policies')->restrictOnDelete();
        });

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('request_key', 64)->unique();
            $table->string('governing_entity', 150);
            $table->string('account_context', 150);
            $table->string('business_context', 150);
            $table->string('operation', 150);
            $table->string('target_reference', 150);
            $table->string('requester_reference', 150);
            $table->jsonb('beneficiary_references');
            $table->jsonb('frozen_payload');
            $table->char('payload_hash', 64);
            $table->jsonb('frozen_requirements');
            $table->jsonb('frozen_candidates');
            $table->jsonb('frozen_contract');
            $table->timestampTz('valid_from', 6);
            $table->timestampTz('valid_until', 6);
            $table->string('state', 20);
            $table->string('execution_control', 30)->default('ready');
            $table->unsignedInteger('current_stage')->nullable();
            $table->string('execution_attempt_id', 150)->nullable();
            $table->uuid('integrity_incident_id')->nullable();
            $table->timestampTz('approved_at', 6)->nullable();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['operation', 'request_key'], 'approval_request_operation_key');
        });
        DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_request_state CHECK (state IN ('pending', 'approved', 'completed', 'rejected', 'withdrawn', 'expired', 'invalidated', 'execution_failed'))");
        DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_request_execution_control CHECK (execution_control IN ('ready', 'uncertain', 'integrity_incident', 'reconciled'))");
        DB::statement('ALTER TABLE approval_requests ADD CONSTRAINT approval_request_validity CHECK (valid_until > valid_from)');

        DB::statement("CREATE FUNCTION cbms_reject_approval_request_freeze() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.request_key IS DISTINCT FROM OLD.request_key OR NEW.governing_entity IS DISTINCT FROM OLD.governing_entity OR NEW.account_context IS DISTINCT FROM OLD.account_context OR NEW.business_context IS DISTINCT FROM OLD.business_context OR NEW.operation IS DISTINCT FROM OLD.operation OR NEW.target_reference IS DISTINCT FROM OLD.target_reference OR NEW.requester_reference IS DISTINCT FROM OLD.requester_reference OR NEW.beneficiary_references IS DISTINCT FROM OLD.beneficiary_references OR NEW.frozen_payload IS DISTINCT FROM OLD.frozen_payload OR NEW.payload_hash IS DISTINCT FROM OLD.payload_hash OR NEW.frozen_requirements IS DISTINCT FROM OLD.frozen_requirements OR NEW.frozen_candidates IS DISTINCT FROM OLD.frozen_candidates OR NEW.frozen_contract IS DISTINCT FROM OLD.frozen_contract OR NEW.valid_from IS DISTINCT FROM OLD.valid_from OR NEW.valid_until IS DISTINCT FROM OLD.valid_until THEN RAISE EXCEPTION 'Frozen approval request evidence is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER approval_request_frozen_fields BEFORE UPDATE ON approval_requests FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_request_freeze()');

        Schema::create('approval_request_stages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->string('stage_key', 100);
            $table->unsignedInteger('ordinal');
            $table->unsignedInteger('required_count');
            $table->string('status', 20);
            $table->jsonb('frozen_candidates');
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
            $table->unique(['request_id', 'stage_key'], 'approval_request_stage_identity');
            $table->unique(['request_id', 'ordinal'], 'approval_request_stage_order');
        });
        DB::statement("ALTER TABLE approval_request_stages ADD CONSTRAINT approval_request_stage_status CHECK (status IN ('pending', 'approved'))");

        Schema::create('approval_request_candidates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->uuid('stage_id');
            $table->string('reviewer_reference', 150);
            $table->string('reviewer_kind', 10);
            $table->string('status', 20);
            $table->string('exclusion_reason', 500)->nullable();
            $table->timestampTz('excluded_at', 6)->nullable();
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
            $table->foreign('stage_id')->references('id')->on('approval_request_stages')->restrictOnDelete();
            $table->unique(['stage_id', 'reviewer_reference'], 'approval_candidate_identity');
        });
        DB::statement("ALTER TABLE approval_request_candidates ADD CONSTRAINT approval_candidate_kind CHECK (reviewer_kind IN ('user', 'role'))");
        DB::statement("ALTER TABLE approval_request_candidates ADD CONSTRAINT approval_candidate_status CHECK (status IN ('frozen', 'excluded'))");

        Schema::create('approval_request_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->uuid('stage_id');
            $table->string('reviewer_reference', 150);
            $table->string('decision', 10);
            $table->char('eligibility_fingerprint', 64);
            $table->jsonb('facts');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
            $table->foreign('stage_id')->references('id')->on('approval_request_stages')->restrictOnDelete();
            $table->unique(['stage_id', 'reviewer_reference'], 'approval_decision_identity');
        });
        DB::statement("ALTER TABLE approval_request_decisions ADD CONSTRAINT approval_decision_value CHECK (decision IN ('approve', 'reject'))");
        DB::statement("CREATE FUNCTION cbms_reject_approval_decision_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Approval decisions are immutable'; END \$\$");
        DB::statement('CREATE TRIGGER approval_decision_immutable BEFORE UPDATE OR DELETE ON approval_request_decisions FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_decision_mutation()');

        Schema::create('approval_request_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->string('event', 50);
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20)->nullable();
            $table->string('actor_reference', 150);
            $table->jsonb('facts');
            $table->timestampTz('effective_at', 6);
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
        });
        DB::statement("CREATE FUNCTION cbms_reject_approval_event_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Approval request history is append only'; END \$\$");
        DB::statement('CREATE TRIGGER approval_request_event_immutable BEFORE UPDATE OR DELETE ON approval_request_events FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_event_mutation()');

        Schema::create('approval_integrity_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->string('attempt_id', 150)->nullable();
            $table->string('kind', 50);
            $table->string('status', 20);
            $table->jsonb('evidence');
            $table->timestampTz('occurred_at', 6);
            $table->timestampTz('resolved_at', 6)->nullable();
            $table->foreign('request_id')->references('id')->on('approval_requests')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE approval_integrity_incidents ADD CONSTRAINT approval_incident_status CHECK (status IN ('open', 'reconciled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_integrity_incidents');
        Schema::dropIfExists('approval_request_events');
        Schema::dropIfExists('approval_request_decisions');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_decision_mutation()');
        Schema::dropIfExists('approval_request_candidates');
        Schema::dropIfExists('approval_request_stages');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_event_mutation()');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_request_freeze()');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_policy_history');
        Schema::dropIfExists('approval_policy_stages');
        Schema::dropIfExists('approval_policy_conditions');
        Schema::dropIfExists('approval_policies');
    }
};
