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
    public function __construct(
        private MainPortalSessionOperations $sessions,
        private MainPortalInstallationAccess $installation,
    ) {}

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
        $portal = $this->installation->resolve($target, $ingress, $account);

        // The target check above is deliberately separate from the ledger's
        // account/session checks: a valid account must not authenticate through
        // a different Main Portal target or a non-platform ingress.
        return $this->sessions->admit(
            $account, $identity, $userCode, $identifierKind, $identifier, $password, $mfaCode,
            $requestRestrictedAdmission,
        );
    }

    /** @return list<array{id: string, client?: string}> */
    public function restrictedAdmissionOptions(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
    ): array {
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->restrictedSelection($account, $flow, $secret);
    }

    /** @return array{id: string, secret: string} */
    public function completeRestrictedAdmission(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $selectedSession,
    ): array {
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->admitAfterSelection($account, $flow, $secret, $selectedSession);
    }

    /** @return 'logged_out'|'revoked'|'expired' The actual current terminal outcome. */
    public function logout(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): string {
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->logout($account, $session, $secret);
    }

    /** Verify the protected Owner identity after normal session admission; no session is issued here. */
    public function assertOwnerSession(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): void {
        $portal = $this->installation->resolve($target, $ingress, $account);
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
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->ownActive($account, $session, $secret);
    }

    /** @return list<array{id: string, event: string, session: string, recorded_at: string}> */
    public function ownSecurityActivity(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        int $limit = 50,
    ): array {
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->ownSecurityActivity($account, $session, $secret, $limit);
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
        $this->installation->resolve($target, $ingress, $account);
        $this->sessions->logoutAll($account, $session, $secret, $password, $mfaCode);
    }

    public function logoutOthers(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode = null,
    ): void {
        $this->installation->resolve($target, $ingress, $account);
        $this->sessions->logoutOthers($account, $session, $secret, $password, $mfaCode);
    }

    /**
     * @param  non-empty-list<CanonicalIdentifier>  $sessions
     * @return list<array{session:string,outcome:'logged_out'|'revoked'|'expired'}>
     */
    public function revokeOwn(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        array $sessions,
    ): array {
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->revokeOwn($account, $current, $secret, $password, $mfaCode, $sessions);
    }

    public function reportSuspicious(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        CanonicalIdentifier $suspiciousSession,
    ): string {
        $this->installation->resolve($target, $ingress, $account);

        return $this->sessions->reportSuspicious($account, $current, $secret, $password, $mfaCode, $suspiciousSession);
    }
}
