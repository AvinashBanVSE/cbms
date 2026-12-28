<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedOwnerHandover;
use App\Application\Installation\RequestAttributeProtectedOwnerHandover;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProtectedConsoleOwnerHandoverControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_code_route_delegates_to_the_protected_installation_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $portal = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $set = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $handover = $this->createMock(ProtectedOwnerHandover::class);
        $handover->expects(self::once())->method('assertVerifiedSubject')->with($target, $account);
        $handover->expects(self::once())->method('recordAuthorizedDisclosure')->with($target, $account);
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::once())->method('assertAuthorized')->with($target, ProtectedConsolePurpose::ProtectedOwnerCodeHandover);
        DB::table('installation_controls')->insert([
            'target_id' => $target->value, 'state' => 'uninitialized', 'generation' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('owner_masters')->insert([
            'id' => $owner->value, 'owner_type' => 'individual', 'official_name' => 'Verified owner',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_sets')->insert([
            'id' => $set->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'set_id' => $set->value,
            'owner_id' => $owner->value, 'created_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $target->value, 'ownership_set_id' => $set->value,
            'legal_name' => 'Actual legal name', 'legal_form' => 'Private Limited', 'created_at' => now(),
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'portal_id' => $portal->value,
            'trading_name' => 'Actual trading name', 'association_reference' => 'verified-association', 'created_at' => now(),
        ]);
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => 'owner@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('main_account_bindings')->insert([
            'user_id' => $account->value, 'portal_id' => $portal->value, 'created_at' => now(),
        ]);
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal->value, 'account_id' => $account->value,
            'role_id' => CanonicalIdentifier::generate()->value, 'assignment_id' => CanonicalIdentifier::generate()->value,
            'created_at' => now(),
        ]);
        $issued = now();
        DB::table('installation_controls')->where('target_id', $target->value)->update(['state' => 'preparing', 'generation' => 2]);
        DB::table('deployment_secrets')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'target_id' => $target->value, 'generation' => 2,
            'operator_reference' => 'authorized-console', 'verifier_reference' => 'protected-reference',
            'state' => 'consumed', 'issued_at' => $issued, 'expires_at' => $issued->copy()->addMinutes(15),
            'consumed_at' => now(),
        ]);
        DB::table('installation_controls')->where('target_id', $target->value)->update(['state' => 'installed', 'installed_at' => now()]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->app->instance(ProtectedConsoleAuthority::class, $authority);
        $this->app->instance(ProtectedOwnerHandover::class, $handover);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-code', ['account' => $account->value])
            ->assertOk()->assertJsonStructure(['user_code'])
            ->assertJsonPath('user_code', DB::table('user_masters')->where('id', $account->value)->value('user_code'));
    }

    public function test_request_attribute_handover_requires_the_exact_prequalified_edge(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $handover = $this->createMock(ProtectedOwnerHandover::class);
        $handover->expects(self::once())->method('assertVerifiedSubject')->with($target, $account);
        $handover->expects(self::once())->method('recordAuthorizedDisclosure')->with($target, $account);
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/owner-code');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1));
        $request->attributes->set(RequestAttributeProtectedOwnerHandover::ATTRIBUTE, $handover);

        $adapter = new RequestAttributeProtectedOwnerHandover($request);
        $adapter->assertVerifiedSubject($target, $account);
        $adapter->recordAuthorizedDisclosure($target, $account);
    }

    public function test_request_attribute_handover_rejects_non_platform_ingress_before_disclosure(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $handover = $this->createMock(ProtectedOwnerHandover::class);
        $handover->expects(self::never())->method('assertVerifiedSubject');
        $handover->expects(self::never())->method('recordAuthorizedDisclosure');
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/owner-code');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 1));
        $request->attributes->set(RequestAttributeProtectedOwnerHandover::ATTRIBUTE, $handover);

        $this->expectExceptionMessage('Protected console ingress unavailable.');
        (new RequestAttributeProtectedOwnerHandover($request))->assertVerifiedSubject($target, $account);
    }

    public function test_owner_code_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();

        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-code', ['account' => $account->value])
            ->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
