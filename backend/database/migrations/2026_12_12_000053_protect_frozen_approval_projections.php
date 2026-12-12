<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE OR REPLACE FUNCTION cbms_reject_approval_request_freeze() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.request_key IS DISTINCT FROM OLD.request_key OR NEW.governing_entity IS DISTINCT FROM OLD.governing_entity OR NEW.account_context IS DISTINCT FROM OLD.account_context OR NEW.business_context IS DISTINCT FROM OLD.business_context OR NEW.operation IS DISTINCT FROM OLD.operation OR NEW.target_reference IS DISTINCT FROM OLD.target_reference OR NEW.requester_reference IS DISTINCT FROM OLD.requester_reference OR NEW.beneficiary_references IS DISTINCT FROM OLD.beneficiary_references OR NEW.frozen_payload IS DISTINCT FROM OLD.frozen_payload OR NEW.payload_hash IS DISTINCT FROM OLD.payload_hash OR NEW.frozen_requirements IS DISTINCT FROM OLD.frozen_requirements OR NEW.frozen_candidates IS DISTINCT FROM OLD.frozen_candidates OR NEW.frozen_contract IS DISTINCT FROM OLD.frozen_contract OR NEW.request_fingerprint IS DISTINCT FROM OLD.request_fingerprint OR NEW.valid_from IS DISTINCT FROM OLD.valid_from OR NEW.valid_until IS DISTINCT FROM OLD.valid_until THEN RAISE EXCEPTION 'Frozen approval request evidence is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement("CREATE FUNCTION cbms_reject_approval_stage_freeze() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.request_id IS DISTINCT FROM OLD.request_id OR NEW.stage_key IS DISTINCT FROM OLD.stage_key OR NEW.ordinal IS DISTINCT FROM OLD.ordinal OR NEW.required_count IS DISTINCT FROM OLD.required_count OR NEW.policy_id IS DISTINCT FROM OLD.policy_id OR NEW.policy_version IS DISTINCT FROM OLD.policy_version OR NEW.qualified_key IS DISTINCT FROM OLD.qualified_key OR NEW.mode IS DISTINCT FROM OLD.mode OR NEW.reviewer_constraint IS DISTINCT FROM OLD.reviewer_constraint OR NEW.frozen_candidates IS DISTINCT FROM OLD.frozen_candidates THEN RAISE EXCEPTION 'Frozen approval stage evidence is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER approval_request_stage_frozen_fields BEFORE UPDATE ON approval_request_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_stage_freeze()');
        DB::statement("CREATE FUNCTION cbms_reject_approval_candidate_freeze() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.request_id IS DISTINCT FROM OLD.request_id OR NEW.stage_id IS DISTINCT FROM OLD.stage_id OR NEW.reviewer_reference IS DISTINCT FROM OLD.reviewer_reference OR NEW.reviewer_kind IS DISTINCT FROM OLD.reviewer_kind THEN RAISE EXCEPTION 'Frozen approval candidate evidence is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER approval_request_candidate_frozen_fields BEFORE UPDATE ON approval_request_candidates FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_candidate_freeze()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS approval_request_candidate_frozen_fields ON approval_request_candidates');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_candidate_freeze()');
        DB::statement('DROP TRIGGER IF EXISTS approval_request_stage_frozen_fields ON approval_request_stages');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_approval_stage_freeze()');
    }
};
