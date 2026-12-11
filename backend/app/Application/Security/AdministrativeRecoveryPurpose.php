<?php

declare(strict_types=1);

namespace App\Application\Security;

enum AdministrativeRecoveryPurpose: string
{
    case Password = 'admin-password';
    case Authenticator = 'admin-authenticator';
    case Combined = 'admin-combined';

    public function resetsPassword(): bool
    {
        return $this !== self::Authenticator;
    }

    public function replacesAuthenticator(): bool
    {
        return $this !== self::Password;
    }
}
