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

    public function logout(
        CanonicalIdentifier $account,
        CanonicalIdentifier $id,
        #[SensitiveParameter] string $secret,
    ): void;

    public function assertCurrent(
        CanonicalIdentifier $account,
        CanonicalIdentifier $id,
        #[SensitiveParameter] string $secret,
    ): void;
}
