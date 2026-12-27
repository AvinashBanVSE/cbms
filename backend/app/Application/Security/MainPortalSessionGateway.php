<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\CanonicalIngress;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Protected GF-05C Main Portal authentication boundary.
 *
 * This is an internal backend contract, not a route or an edge adapter. A
 * trusted edge must supply the verified platform ingress and exact target;
 * the gateway additionally binds the account to the installed Main Portal
 * before delegating credential and session policy to the canonical ledger.
 */
final readonly class MainPortalSessionGateway implements MainPortalSessionGatewayContract
{
    public function __construct(private MainPortalSessionOperations $sessions) {}

    /** @return array{id: string, secret: string, restricted?: true, purpose?: 'password-change'} */
    public function login(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $identity,
        string $userCode,
        string $identifierKind,
        string $identifier,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode = null,
        bool $requestRestrictedAdmission = false,
    ): array {
        $portal = $this->assertInstalledMainPortal($target, $ingress, $account);

        // The target check above is deliberately separate from the ledger's
        // account/session checks: a valid account must not authenticate through
        // a different Main Portal target or a non-platform ingress.
        return $this->sessions->admit(
            $account, $identity, $userCode, $identifierKind, $identifier, $password, $mfaCode,
            $requestRestrictedAdmission,
        );
    }

    public function logout(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): void {
        $this->assertInstalledMainPortal($target, $ingress, $account);
        $this->sessions->logout($account, $session, $secret);
    }

    /** Verify the protected Owner identity after normal session admission; no session is issued here. */
    public function assertOwnerSession(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): void {
        $portal = $this->assertInstalledMainPortal($target, $ingress, $account);
        $this->sessions->assertCurrent($account, $session, $secret);

        $protected = DB::table('protected_root_identity as root')
            ->join('main_portal_identity as portal', 'portal.id', '=', 'root.portal_id')
            ->where('portal.id', $portal)->where('root.account_id', $account->value)->exists();
        if (! $protected) {
            throw new InvalidArgumentException('Protected Main Portal owner unavailable.');
        }
    }

    /** @return list<array{id: string, client?: string, current: bool}> */
    public function ownSessions(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): array {
        $this->assertInstalledMainPortal($target, $ingress, $account);

        return $this->sessions->ownActive($account, $session, $secret);
    }

    public function logoutAll(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode = null,
    ): void {
        $this->assertInstalledMainPortal($target, $ingress, $account);
        $this->sessions->logoutAll($account, $session, $secret, $password, $mfaCode);
    }

    /** @param non-empty-list<CanonicalIdentifier> $sessions */
    public function revokeOwn(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        array $sessions,
    ): void {
        $this->assertInstalledMainPortal($target, $ingress, $account);
        $this->sessions->revokeOwn($account, $current, $secret, $password, $mfaCode, $sessions);
    }

    private function assertInstalledMainPortal(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
    ): string {
        if ($ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Main Portal ingress unavailable.');
        }

        $portal = DB::table('main_portal_identity as portal')
            ->join('installation_controls as control', 'control.target_id', '=', 'portal.target_id')
            ->where('portal.target_id', $target->value)
            ->where('control.state', 'installed')
            ->sharedLock()
            ->value('portal.id');
        if (! is_string($portal)) {
            throw new InvalidArgumentException('Main Portal is not installed.');
        }
        if (! DB::table('main_account_bindings')->where('user_id', $account->value)
            ->where('portal_id', $portal)->exists()) {
            throw new InvalidArgumentException('Main Portal account binding unavailable.');
        }

        return $portal;
    }
}
