<?php

declare(strict_types=1);

use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicy;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicySource;
use App\Application\Approval\ApprovalPolicyState;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalStage;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\OperationRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApprovalOperationFake;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Laravel's console exception handler may render uncaught exceptions but leave a direct
// PHP invocation with exit status 0. This verifier is a mandatory CI gate, so failures
// must propagate to the shell and stop the populated-migration workflow.
set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
});

if (getenv('APP_ENV') !== 'testing' || getenv('CBMS_TEST_DB_MODE') !== 'migration'
    || getenv('CBMS_TEST_DB_ROLE') !== 'cbms_test_migrator') {
    throw new RuntimeException('Populated upgrade requires the isolated migration identity.');
}

// Preserve actual rows produced by the sole Approval implementation, not reconstructed snapshots.
$approvalSnapshot = static function (): string {
    $rows = [];
    foreach (['approval_policies', 'approval_policy_revisions', 'approval_policy_conditions', 'approval_policy_stages',
        'approval_policy_history', 'approval_requests', 'approval_request_stages', 'approval_request_candidates',
        'approval_request_decisions', 'approval_request_events', 'approval_integrity_incidents',
        'approval_request_terminal_events', 'approval_execution_evidence', 'execution_attempts', 'mandatory_audit', 'durable_outbox'] as $table) {
        $rows[$table] = DB::table($table)->orderBy('id')->get()->all();
    }

    return json_encode($rows, JSON_THROW_ON_ERROR);
};
$preservationFile = getenv('CBMS_APPROVAL_PRESERVATION_FILE');
if (! is_string($preservationFile) || $preservationFile === '') {
    throw new RuntimeException('Canonical preservation requires its isolated temporary snapshot path.');
}

$foundationSnapshot = static function (array $tables): string {
    $snapshot = [];
    foreach ($tables as $table) {
        $rows = array_map(static fn (object $row): string => json_encode($row, JSON_THROW_ON_ERROR), DB::table($table)->get()->all());
        sort($rows, SORT_STRING);
        $snapshot[$table] = $rows;
    }

    return json_encode($snapshot, JSON_THROW_ON_ERROR);
};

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
    $tables = array_map(static fn (object $table): string => $table->tablename,
        DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename <> 'migrations' ORDER BY tablename"));
    $foundation = json_encode(['tables' => $tables, 'snapshot' => $foundationSnapshot($tables)], JSON_THROW_ON_ERROR);
    if (file_put_contents($preservationFile.'.foundation', $foundation, LOCK_EX) !== strlen($foundation)) {
        throw new RuntimeException('Foundation preservation snapshot could not be recorded.');
    }
} elseif ($mode === 'verify-foundation') {
    if (! is_file($preservationFile.'.foundation')) {
        throw new RuntimeException('Foundation preservation snapshot is unavailable.');
    }
    $before = json_decode((string) file_get_contents($preservationFile.'.foundation'), true, flags: JSON_THROW_ON_ERROR);
    if ($before['snapshot'] !== $foundationSnapshot($before['tables'])) {
        throw new RuntimeException('Canonical Approval installation changed existing Foundation records.');
    }
    echo "Canonical Approval installation preserved exact populated Foundation records.\n";
} elseif ($mode === 'populate-approval') {
    // Reuse the existing non-serving operation fixture; do not duplicate the business writer.
    DB::transaction(static function (): void {
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'main', 'main', 'main',
            ApprovalPolicySource::BUSINESS, null, 'roles.create', [], [],
            [new ApprovalStage('review', 0, 1, [['kind' => 'role', 'reference' => 'role-a']])], 1,
            ApprovalPolicyState::ACTIVE, 'fixture-admin', ['fixture' => 'canonical-preservation']);
        (new ApprovalPolicyStore)->create($policy, 'fixture-admin', 'Canonical preservation fixture');
        $operation = new ApprovalOperationFake;
        $operation->identityValue = 'roles.create';
        $operations = new ApprovalOperationRegistry(app(OperationRegistry::class));
        $operations->register($operation);
        $service = new ApprovalService(new ApprovalPolicyResolver, new ExecutionTransaction(new EventRegistry), new AttemptReconciler, $operations);
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'main', 'main', 'roles.create', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'main', 'main', 'roles.create', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'canonical-approval-request'), $requester, ['amount' => 1],
            CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $service->execute($submission->requestId, $operation, $reviewer);
    });
    $snapshot = $approvalSnapshot();
    if (file_put_contents($preservationFile, $snapshot, LOCK_EX) !== strlen($snapshot)) {
        throw new RuntimeException('Canonical preservation snapshot could not be recorded.');
    }
    echo "Populated canonical Approval records through the authoritative service.\n";
} elseif ($mode === 'verify') {
    $rows = DB::table('user_business_association_history')->orderBy('version')->get()->all();
    if (count($rows) !== 2 || $rows[0]->action !== 'establish' || $rows[1]->action !== 'suspend'
        || $rows[0]->scope_review_required !== false || $rows[1]->scope_review_required !== true
        || DB::table('clearance_association_restoration_reviews')->count() !== 0) {
        throw new RuntimeException('The populated upgrade did not preserve the historical association review requirement.');
    }
    echo "Preserved both pre-upgrade rows and conservatively retained the suspend review requirement.\n";
    $request = DB::table('approval_requests')->where('request_key', hash('sha256', 'canonical-approval-request'))->first();
    if ($request === null || $request->state !== 'completed' || ! is_file($preservationFile)
        || file_get_contents($preservationFile) !== $approvalSnapshot()) {
        throw new RuntimeException('Populated migration changed canonical Approval records or evidence.');
    }
    echo "Preserved exact canonical Approval records, immutable revisions, decisions and evidence.\n";
} else {
    throw new RuntimeException('Usage: verify-gf04b-upgrade.php populate|verify-foundation|populate-approval|verify');
}
