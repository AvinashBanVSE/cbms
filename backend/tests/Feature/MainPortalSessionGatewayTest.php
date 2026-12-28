<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Security\MainPortalInstallationAccess;
use App\Application\Security\MainPortalSessionGateway;
use App\Application\Security\MainPortalSessionOperations;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class MainPortalSessionGatewayTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{target: CanonicalIdentifier, account: CanonicalIdentifier, identity: CanonicalIdentifier, code: string, email: string} */
    private function installedMain(): array
    {
        $now = now();
        $target = CanonicalIdentifier::generate();
        $portal = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $identity = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $set = CanonicalIdentifier::generate();
        $email = $account->value.'@example.test';

        DB::table('installation_controls')->insert([
            'target_id' => $target->value, 'state' => 'uninitialized', 'generation' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('owner_masters')->insert([
            'id' => $owner->value, 'owner_type' => 'individual', 'official_name' => 'Verified Owner',
            'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ownership_sets')->insert([
            'id' => $set->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ownership_links')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'set_id' => $set->value,
            'owner_id' => $owner->value, 'created_at' => $now,
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $target->value,
            'ownership_set_id' => $set->value, 'legal_name' => 'CBMS Main Portal',
            'legal_form' => 'Private Limited', 'created_at' => $now,
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'portal_id' => $portal->value,
            'trading_name' => 'CBMS', 'association_reference' => 'verified-association',
            'created_at' => $now,
        ]);
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => $email, 'email_verified' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('main_account_bindings')->insert([
            'user_id' => $account->value, 'portal_id' => $portal->value, 'created_at' => $now,
        ]);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        DB::table('account_session_identities')->insert([
            'id' => $identity->value, 'user_id' => $account->value, 'context_kind' => 'main',
            'business_id' => $portal->value, 'created_at' => $now,
        ]);
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal->value, 'account_id' => $account->value,
            'role_id' => CanonicalIdentifier::generate()->value,
            'assignment_id' => CanonicalIdentifier::generate()->value, 'created_at' => $now,
        ]);
        DB::table('installation_controls')->where('target_id', $target->value)->update([
            'state' => 'preparing', 'generation' => 2,
        ]);
        $secret = CanonicalIdentifier::generate();
        DB::table('deployment_secrets')->insert([
            'id' => $secret->value, 'target_id' => $target->value, 'generation' => 2,
            'operator_reference' => 'authorized-console', 'verifier_reference' => 'protected-reference',
            'state' => 'issued', 'issued_at' => $now, 'expires_at' => $now->copy()->addMinutes(15),
        ]);
        DB::table('deployment_secrets')->where('id', $secret->value)->update([
            'state' => 'consumed', 'consumed_at' => now(),
        ]);
        DB::table('installation_controls')->where('target_id', $target->value)->update([
            'state' => 'installed', 'installed_at' => now(),
        ]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        return [
            'target' => $target, 'account' => $account, 'identity' => $identity,
            'code' => (string) DB::table('user_masters')->where('id', $account->value)->value('user_code'),
            'email' => $email,
        ];
    }

    public function test_login_and_logout_delegate_only_after_exact_installed_main_binding(): void
    {
        $fixture = $this->installedMain();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1);
        $session = CanonicalIdentifier::generate();
        $secret = 'gateway-session-secret';

        $ledger = $this->createMock(MainPortalSessionOperations::class);
        $ledger->expects(self::once())->method('admit')->with(
            $fixture['account'], $fixture['identity'], $fixture['code'], 'email', $fixture['email'],
            'gateway-password', null, false,
        )->willReturn(['id' => $session->value, 'secret' => $secret]);

        $gateway = new MainPortalSessionGateway($ledger, new MainPortalInstallationAccess);
        self::assertSame(['id' => $session->value, 'secret' => $secret], $gateway->login(
            $fixture['target'], $ingress, $fixture['account'], $fixture['identity'], $fixture['code'],
            'email', $fixture['email'], 'gateway-password',
        ));

        $logoutLedger = $this->createMock(MainPortalSessionOperations::class);
        $logoutLedger->expects(self::once())->method('logout')->with($fixture['account'], $session, $secret)
            ->willReturn('logged_out');
        self::assertSame('logged_out', (new MainPortalSessionGateway($logoutLedger, new MainPortalInstallationAccess))->logout(
            $fixture['target'], $ingress, $fixture['account'], $session, $secret,
        ));

        $ownerLedger = $this->createMock(MainPortalSessionOperations::class);
        $ownerLedger->expects(self::once())->method('assertCurrent')->with($fixture['account'], $session, $secret);
        (new MainPortalSessionGateway($ownerLedger, new MainPortalInstallationAccess))->assertOwnerSession(
            $fixture['target'], $ingress, $fixture['account'], $session, $secret,
        );

        $sessionLedger = $this->createMock(MainPortalSessionOperations::class);
        $sessionLedger->expects(self::once())->method('ownActive')->with($fixture['account'], $session, $secret)
            ->willReturn([['id' => $session->value, 'client' => 'web', 'current' => true]]);
        self::assertSame([['id' => $session->value, 'client' => 'web', 'current' => true]], (new MainPortalSessionGateway($sessionLedger, new MainPortalInstallationAccess))->ownSessions(
            $fixture['target'], $ingress, $fixture['account'], $session, $secret,
        ));

        $activityLedger = $this->createMock(MainPortalSessionOperations::class);
        $activity = [['id' => CanonicalIdentifier::generate()->value, 'event' => 'security.login_succeeded',
            'session' => $session->value, 'recorded_at' => '2026-12-22T12:00:00Z']];
        $activityLedger->expects(self::once())->method('ownSecurityActivity')->with(
            $fixture['account'], $session, $secret, 2,
        )->willReturn($activity);
        self::assertSame($activity, (new MainPortalSessionGateway($activityLedger, new MainPortalInstallationAccess))->ownSecurityActivity(
            $fixture['target'], $ingress, $fixture['account'], $session, $secret, 2,
        ));

        $logoutAllLedger = $this->createMock(MainPortalSessionOperations::class);
        $logoutAllLedger->expects(self::once())->method('logoutAll')->with($fixture['account'], $session, $secret, 'fresh-password', 'fresh-mfa');
        (new MainPortalSessionGateway($logoutAllLedger, new MainPortalInstallationAccess))->logoutAll(
            $fixture['target'], $ingress, $fixture['account'], $session, $secret, 'fresh-password', 'fresh-mfa',
        );

        $selected = CanonicalIdentifier::generate();
        $revokeLedger = $this->createMock(MainPortalSessionOperations::class);
        $revokeLedger->expects(self::once())->method('revokeOwn')->with(
            $fixture['account'], $session, $secret, 'fresh-password', 'fresh-mfa', [$selected],
        )->willReturn([['session' => $selected->value, 'outcome' => 'revoked']]);
        self::assertSame([['session' => $selected->value, 'outcome' => 'revoked']], (new MainPortalSessionGateway($revokeLedger, new MainPortalInstallationAccess))->revokeOwn(
            $fixture['target'], $ingress, $fixture['account'], $session, $secret, 'fresh-password', 'fresh-mfa', [$selected],
        ));
    }

    public function test_restricted_admission_selection_uses_the_installed_main_binding(): void
    {
        $fixture = $this->installedMain();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1);
        $flow = CanonicalIdentifier::generate();
        $selected = CanonicalIdentifier::generate();
        $issued = ['id' => CanonicalIdentifier::generate()->value, 'secret' => 'new-session-secret'];
        $options = [['id' => $selected->value, 'client' => 'web']];
        $ledger = $this->createMock(MainPortalSessionOperations::class);
        $ledger->expects(self::once())->method('restrictedSelection')->with(
            $fixture['account'], $flow, 'restricted-flow-secret',
        )->willReturn($options);
        $ledger->expects(self::once())->method('admitAfterSelection')->with(
            $fixture['account'], $flow, 'restricted-flow-secret', $selected,
        )->willReturn($issued);
        $gateway = new MainPortalSessionGateway($ledger, new MainPortalInstallationAccess);

        self::assertSame($options, $gateway->restrictedAdmissionOptions(
            $fixture['target'], $ingress, $fixture['account'], $flow, 'restricted-flow-secret',
        ));
        self::assertSame($issued, $gateway->completeRestrictedAdmission(
            $fixture['target'], $ingress, $fixture['account'], $flow, 'restricted-flow-secret', $selected,
        ));
    }

    public function test_gateway_fails_closed_for_non_platform_or_uninstalled_target(): void
    {
        $ledger = $this->createMock(MainPortalSessionOperations::class);
        $gateway = new MainPortalSessionGateway($ledger, new MainPortalInstallationAccess);
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $identity = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Main Portal ingress unavailable.');
        $gateway->login(
            $target,
            CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 1),
            $account, $identity, 'AB0001', 'email', 'owner@example.test', 'gateway-password',
        );
    }

    public function test_gateway_rejects_platform_ingress_before_session_ledger_when_not_installed(): void
    {
        $ledger = $this->createMock(MainPortalSessionOperations::class);
        $gateway = new MainPortalSessionGateway($ledger, new MainPortalInstallationAccess);
        $target = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Main Portal is not installed.');
        $gateway->logout(
            $target,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1),
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'gateway-session-secret',
        );
    }

    public function test_gateway_rejects_an_installed_main_account_without_protected_owner_identity(): void
    {
        $fixture = $this->installedMain();
        $ordinary = CanonicalIdentifier::generate();
        $now = now();
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        DB::table('user_masters')->insert([
            'id' => $ordinary->value, 'email' => $ordinary->value.'@example.test',
            'email_verified' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $portal = DB::table('main_portal_identity')->where('target_id', $fixture['target']->value)->value('id');
        DB::table('main_account_bindings')->insert([
            'user_id' => $ordinary->value, 'portal_id' => $portal, 'created_at' => $now,
        ]);

        $ledger = $this->createMock(MainPortalSessionOperations::class);
        $ledger->expects(self::once())->method('assertCurrent')->with(
            $ordinary, self::isInstanceOf(CanonicalIdentifier::class), 'owner-session-secret',
        );
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Protected Main Portal owner unavailable.');
        (new MainPortalSessionGateway($ledger, new MainPortalInstallationAccess))->assertOwnerSession(
            $fixture['target'], CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1),
            $ordinary, CanonicalIdentifier::generate(), 'owner-session-secret',
        );
    }
}
