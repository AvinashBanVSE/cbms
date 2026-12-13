<?php

declare(strict_types=1);

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('APP_ENV') !== 'testing' || getenv('CBMS_TEST_DB_MODE') !== 'migration'
    || getenv('CBMS_TEST_DB_ROLE') !== 'cbms_test_migrator') {
    throw new RuntimeException('Populated upgrade requires the isolated migration identity.');
}

$mode = $argv[1] ?? '';
if ($mode === 'populate') {
    DB::transaction(static function (): void {
        $organization = CanonicalIdentifier::generate()->value;
        $unit = CanonicalIdentifier::generate()->value;
        $account = CanonicalIdentifier::generate()->value;
        $association = CanonicalIdentifier::generate()->value;
        $at = now();
        $legal = CanonicalIdentifier::generate()->value;
        DB::table('business_legal_identities')->insert([
            'id' => $legal, 'legal_name' => 'Populated upgrade fixture', 'legal_form' => 'Company',
            'created_at' => $at, 'updated_at' => $at,
        ]);
        foreach ([$organization, $unit] as $business) {
            $professional = CanonicalIdentifier::generate()->value;
            DB::table('business_professional_identities')->insert([
                'id' => $professional, 'trading_name' => 'Populated upgrade fixture',
                'legal_identity_id' => $business === $organization ? $legal : null,
                'created_at' => $at, 'updated_at' => $at,
            ]);
            DB::table('business_entities')->insert([
                'id' => $business, 'kind' => $business === $organization ? 'organization' : 'distributor',
                'parent_organization_id' => $business === $organization ? null : $organization,
                'professional_identity_id' => $professional, 'state' => 'Draft', 'version' => 1,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        DB::table('tenant_contexts')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'organization_id' => $organization, 'created_at' => $at,
        ]);
        DB::table('service_provider_relationships')->insert([
            'organization_id' => $organization, 'provider_kind' => 'main', 'version' => 1, 'effective_at' => $at,
        ]);
        DB::table('user_masters')->insert([
            'id' => $account, 'email' => $account.'@example.test', 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('customer_account_bindings')->insert([
            'user_id' => $account, 'organization_id' => $organization, 'created_at' => $at,
        ]);
        DB::table('user_business_associations')->insert([
            'id' => $association, 'user_id' => $account, 'unit_id' => $unit, 'created_at' => $at,
        ]);
        DB::table('user_business_association_history')->insert([
            'association_id' => $association, 'version' => 1, 'action' => 'establish',
            'actor_id' => $account, 'actor_context_id' => $organization,
            'reason' => 'Pre-upgrade association evidence', 'recorded_at' => $at,
        ]);
        DB::table('user_business_associations')->where('id', $association)->update(['suspended_at' => now()]);
        DB::table('user_business_association_history')->insert([
            'association_id' => $association, 'version' => 2, 'action' => 'suspend',
            'actor_id' => $account, 'actor_context_id' => $organization,
            'reason' => 'Pre-upgrade eligibility is unresolved', 'recorded_at' => now(),
        ]);
    });
    echo "Populated pre-000048 association history.\n";
} elseif ($mode === 'populate-approval') {
    DB::transaction(static function (): void {
        $policy = CanonicalIdentifier::generate()->value;
        $request = CanonicalIdentifier::generate()->value;
        $stage = CanonicalIdentifier::generate()->value;
        $candidate = CanonicalIdentifier::generate()->value;
        $decision = CanonicalIdentifier::generate()->value;
        $at = now();
        $payload = ['amount' => 1];
        $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $requestKey = hash('sha256', 'pre-000051-approval-request');
        $stageKey = 'review';
        $qualified = 'legacy:'.$stageKey;
        DB::table('approval_policies')->insert([
            'id' => $policy, 'governing_entity' => 'business-1', 'account_context' => 'account-1',
            'business_context' => 'business-1', 'source' => 'business', 'subject_reference' => null,
            'operation' => 'orders.change', 'target_boundary' => json_encode([]),
            'configuration' => json_encode(['condition_joiner' => 'AND']), 'version' => 1, 'state' => 'active',
            'creator_reference' => 'fixture-admin', 'provenance' => json_encode(['fixture' => 'pre-000051-known']),
            'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('approval_policy_stages')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policy, 'policy_version' => 1,
            'stage_key' => $stageKey, 'ordinal' => 0, 'required_count' => 1, 'mode' => 'single',
            'reviewer_selectors' => json_encode([['kind' => 'role', 'reference' => 'role-a']]),
        ]);
        DB::table('approval_policy_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policy, 'version' => 1,
            'action' => 'created', 'from_state' => null, 'to_state' => 'active', 'actor_reference' => 'fixture-admin',
            'reason' => 'Known populated-upgrade fixture', 'facts' => json_encode(['fixture' => true]), 'effective_at' => $at,
        ]);
        $requirements = ['policies' => [['id' => $policy, 'version' => 1, 'state' => 'active']], 'stages' => [[
            'policy_id' => $policy, 'policy_version' => 1, 'key' => $stageKey, 'qualified_key' => $qualified,
            'mode' => 'single', 'reviewer_constraint' => 'distinct_per_stage',
        ]]];
        DB::table('approval_requests')->insert([
            'id' => $request, 'request_key' => $requestKey, 'governing_entity' => 'business-1',
            'account_context' => 'account-1', 'business_context' => 'business-1', 'operation' => 'orders.change',
            'target_reference' => 'target-1', 'requester_reference' => 'requester-1', 'beneficiary_references' => json_encode([]),
            'frozen_payload' => json_encode($payload), 'payload_hash' => $payloadHash,
            'frozen_requirements' => json_encode($requirements), 'frozen_candidates' => json_encode([$stageKey => [['kind' => 'user', 'reference' => 'reviewer-1']]]),
            'frozen_contract' => json_encode(['identity' => 'orders.change', 'version' => 1, 'permission' => 'orders.change.permission', 'target' => 'target-1', 'request_key' => $requestKey, 'payload_hash' => $payloadHash]),
            'valid_from' => now()->subMinute(), 'valid_until' => now()->addHour(), 'state' => 'approved', 'execution_control' => 'ready',
            'current_stage' => 0, 'approved_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('approval_request_stages')->insert([
            'id' => $stage, 'request_id' => $request, 'stage_key' => $stageKey, 'ordinal' => 0, 'required_count' => 1,
            'status' => 'approved', 'frozen_candidates' => json_encode([['kind' => 'user', 'reference' => 'reviewer-1']]),
        ]);
        // Deliberately preserve a conflicting immutable snapshot. The forward
        // recovery must not rewrite this legacy stage using evidence from another mode.
        $mismatchedRequest = CanonicalIdentifier::generate()->value;
        $mismatchedStage = CanonicalIdentifier::generate()->value;
        $mismatchedKey = hash('sha256', 'pre-000051-conflicting-approval-request');
        $mismatchedRequirements = ['policies' => [['id' => $policy, 'version' => 1, 'state' => 'active']], 'stages' => [[
            'policy_id' => $policy, 'policy_version' => 1, 'key' => $stageKey, 'qualified_key' => $qualified,
            'mode' => 'multiple', 'reviewer_constraint' => 'distinct_per_stage',
        ]]];
        DB::table('approval_requests')->insert([
            'id' => $mismatchedRequest, 'request_key' => $mismatchedKey, 'governing_entity' => 'business-1',
            'account_context' => 'account-1', 'business_context' => 'business-1', 'operation' => 'orders.change',
            'target_reference' => 'target-2', 'requester_reference' => 'requester-2', 'beneficiary_references' => json_encode([]),
            'frozen_payload' => json_encode($payload), 'payload_hash' => $payloadHash,
            'frozen_requirements' => json_encode($mismatchedRequirements), 'frozen_candidates' => json_encode([$stageKey => [['kind' => 'user', 'reference' => 'reviewer-2']]]),
            'frozen_contract' => json_encode(['identity' => 'orders.change', 'version' => 1, 'permission' => 'orders.change.permission', 'target' => 'target-2', 'request_key' => $mismatchedKey, 'payload_hash' => $payloadHash]),
            'valid_from' => now()->subMinute(), 'valid_until' => now()->addHour(), 'state' => 'approved', 'execution_control' => 'ready',
            'current_stage' => 0, 'approved_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('approval_request_stages')->insert([
            'id' => $mismatchedStage, 'request_id' => $mismatchedRequest, 'stage_key' => $stageKey, 'ordinal' => 0, 'required_count' => 1,
            'status' => 'approved', 'frozen_candidates' => json_encode([['kind' => 'user', 'reference' => 'reviewer-2']]),
        ]);
        DB::table('approval_request_candidates')->insert([
            'id' => $candidate, 'request_id' => $request, 'stage_id' => $stage, 'reviewer_reference' => 'reviewer-1',
            'reviewer_kind' => 'user', 'status' => 'frozen',
        ]);
        DB::table('approval_request_decisions')->insert([
            'id' => $decision, 'request_id' => $request, 'stage_id' => $stage, 'reviewer_reference' => 'reviewer-1',
            'decision' => 'approve', 'eligibility_fingerprint' => hash('sha256', 'reviewer-1|orders.change|target-1'),
            'facts' => json_encode(['fixture' => true]), 'recorded_at' => $at,
        ]);
        foreach ([['submitted', null, 'pending'], ['decision_recorded', 'pending', 'pending'], ['quorum_reached', 'pending', 'approved']] as $event) {
            DB::table('approval_request_events')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'request_id' => $request, 'event' => $event[0],
                'from_state' => $event[1], 'to_state' => $event[2], 'actor_reference' => 'fixture-admin',
                'facts' => json_encode(['fixture' => true]), 'effective_at' => $at,
            ]);
        }
    });
    echo "Populated known pre-000051 Approval policy/request evidence.\n";
} elseif ($mode === 'simulate-applied-000055') {
    // Reproduce the persisted loss from the earlier 000055 candidate using only
    // isolated synthetic fixtures. Immutable request/revision evidence stays intact.
    DB::transaction(static function (): void {
        $policy = DB::table('approval_policies')->where('creator_reference', 'fixture-admin')->where('operation', 'orders.change')->value('id');
        if ($policy === null) {
            throw new RuntimeException('Missing historical Approval fixture.');
        }
        DB::statement('DROP TRIGGER approval_policy_stage_immutable ON approval_policy_stages');
        DB::statement('DROP TRIGGER approval_request_stage_frozen_fields ON approval_request_stages');
        DB::table('approval_policy_stages')->where('policy_id', $policy)->update(['reviewer_constraint' => 'unknown']);
        $requests = DB::table('approval_requests')->whereIn('request_key', [hash('sha256', 'pre-000051-approval-request'), hash('sha256', 'pre-000051-conflicting-approval-request')])->pluck('id');
        DB::table('approval_request_stages')->whereIn('request_id', $requests)->update([
            'policy_id' => null, 'policy_version' => null, 'qualified_key' => 'legacy:review', 'mode' => 'unknown', 'reviewer_constraint' => 'unknown',
        ]);
        DB::statement('CREATE TRIGGER approval_request_stage_frozen_fields BEFORE UPDATE ON approval_request_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_stage_freeze()');
        DB::statement('CREATE TRIGGER approval_policy_stage_immutable BEFORE UPDATE OR DELETE ON approval_policy_stages FOR EACH ROW EXECUTE FUNCTION cbms_reject_approval_policy_record_mutation()');
    });
    echo "Reproduced historical 000055 evidence loss on isolated fixtures before forward recovery.\n";
} elseif ($mode === 'verify') {
    $rows = DB::table('user_business_association_history')->orderBy('version')->get()->all();
    if (count($rows) !== 2 || $rows[0]->action !== 'establish' || $rows[1]->action !== 'suspend'
        || $rows[0]->scope_lost !== null || $rows[1]->scope_lost !== null
        || DB::table('clearance_association_restoration_reviews')->count() !== 0) {
        throw new RuntimeException('The populated upgrade did not preserve unresolved association evidence.');
    }
    echo "Preserved both pre-upgrade rows with unresolved Scope evidence.\n";
    $policy = DB::table('approval_policies')->where('operation', 'orders.change')->where('creator_reference', 'fixture-admin')->first();
    $request = DB::table('approval_requests')->where('request_key', hash('sha256', 'pre-000051-approval-request'))->first();
    if ($policy === null || DB::table('approval_policy_revisions')->where('policy_id', $policy->id)->where('version', 1)->count() !== 1
        || $request === null || $request->state !== 'approved'
        || DB::table('approval_policy_stages')->where('policy_id', $policy->id)->where('reviewer_constraint', 'distinct_per_stage')->count() !== 1
        || DB::table('approval_request_stages')->where('request_id', $request->id)->where('policy_id', $policy->id)->where('policy_version', 1)
            ->where('qualified_key', $policy->id.':1:review')->where('mode', 'single')->where('reviewer_constraint', 'distinct_per_stage')->count() !== 1
        || DB::table('approval_request_candidates')->where('request_id', $request->id)->count() !== 1
        || DB::table('approval_request_decisions')->where('request_id', $request->id)->where('decision', 'approve')->count() !== 1
        || DB::table('approval_request_events')->where('request_id', $request->id)->count() !== 3
        || $request->request_fingerprint !== null
        || DB::table('approval_request_stages')->where('request_id', DB::table('approval_requests')->where('request_key', hash('sha256', 'pre-000051-conflicting-approval-request'))->value('id'))
            ->where('mode', 'unknown')->where('qualified_key', 'legacy:review')->count() !== 1) {
        throw new RuntimeException('The populated Approval upgrade did not preserve known evidence or keep unavailable legacy fingerprint unknown.');
    }
    echo "Preserved known Approval evidence; unavailable legacy fingerprint remains unknown.\n";
} else {
    throw new RuntimeException('Usage: verify-gf04b-upgrade.php populate|verify');
}
