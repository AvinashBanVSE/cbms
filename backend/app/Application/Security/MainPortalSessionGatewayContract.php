<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\CanonicalIngress;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Protected HTTP adapter contract; it grants no authority beyond the gateway implementation. */
interface MainPortalSessionGatewayContract
{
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
    ): array;

    /** @return list<array{id: string, client?: string}> */
    public function restrictedAdmissionOptions(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
    ): array;

    /** @return array{id: string, secret: string} */
    public function completeRestrictedAdmission(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $selectedSession,
    ): array;

    /** @return 'logged_out'|'revoked'|'expired' The actual current terminal outcome. */
    public function logout(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): string;

    public function assertOwnerSession(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): void;

    /** @return list<array{id: string, client?: string, current: bool}> */
    public function ownSessions(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): array;

    /** @return list<array{id: string, event: string, session: string, recorded_at: string}> */
    public function ownSecurityActivity(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        int $limit = 50,
    ): array;

    public function logoutAll(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode = null,
    ): void;

    public function logoutOthers(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode = null,
    ): void;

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
    ): array;

    /** @return 'revoked'|'expired'|'already_terminal' */
    public function reportSuspicious(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        CanonicalIdentifier $suspiciousSession,
    ): string;
}
