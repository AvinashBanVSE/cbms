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
} elseif ($mode === 'verify') {
    $rows = DB::table('user_business_association_history')->orderBy('version')->get()->all();
    if (count($rows) !== 2 || $rows[0]->action !== 'establish' || $rows[1]->action !== 'suspend'
        || $rows[0]->scope_lost !== null || $rows[1]->scope_lost !== null
        || DB::table('clearance_association_restoration_reviews')->count() !== 0) {
        throw new RuntimeException('The populated upgrade did not preserve unresolved association evidence.');
    }
    echo "Preserved both pre-upgrade rows with unresolved Scope evidence.\n";
} else {
    throw new RuntimeException('Usage: verify-gf04b-upgrade.php populate|verify');
}
