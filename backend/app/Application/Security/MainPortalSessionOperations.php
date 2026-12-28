<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Canonical credential/session operations consumed by the protected Main Portal boundary. */
interface MainPortalSessionOperations
{
    /** @return array{id: string, secret: string, restricted?: true, purpose?: 'password-change'} */
    public function admit(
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
    public function restrictedSelection(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
    ): array;

    /** @return array{id: string, secret: string} */
    public function admitAfterSelection(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $selectedSession,
    ): array;

    /** @return 'logged_out'|'revoked'|'expired' The actual current terminal outcome. */
    public function logout(
        CanonicalIdentifier $account,
        CanonicalIdentifier $id,
        #[SensitiveParameter] string $secret,
    ): string;

    public function assertCurrent(
        CanonicalIdentifier $account,
        CanonicalIdentifier $id,
        #[SensitiveParameter] string $secret,
    ): void;

    /** @return list<array{id: string, client?: string, current: bool}> */
    public function ownActive(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
    ): array;

    /** @return list<array{id: string, event: string, session: string, recorded_at: string}> */
    public function ownSecurityActivity(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        int $limit = 50,
    ): array;

    public function logoutAll(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): void;

    public function logoutOthers(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): void;

    /**
     * @param  non-empty-list<CanonicalIdentifier>  $targets
     * @return list<array{session:string,outcome:'logged_out'|'revoked'|'expired'}>
     */
    public function revokeOwn(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        array $targets,
    ): array;

    /** @return 'revoked'|'expired'|'already_terminal' */
    public function reportSuspicious(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        CanonicalIdentifier $target,
    ): string;
}
