<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\EventRegistry;

/** Exact payload boundaries for the currently registered security events; these grants no disclosure or dispatch authority. */
final class SecurityEventContracts
{
    public const LOGIN_SUCCEEDED = 'security.login_succeeded';

    public const TOKEN_REPLAY = 'security.token_replay';

    public const SESSIONS_LOGGED_OUT_ALL = 'security.sessions_logged_out_all';

    public const SESSION_REVOKED = 'security.session_revoked';

    public const RECOVERY_INITIATED = 'security.recovery_initiated';

    public const RECOVERY_COMPLETED = 'security.recovery_completed';

    public static function register(EventRegistry $events): void
    {
        $events->register(self::LOGIN_SUCCEEDED, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
            'client' => ['web', 'desktop', 'mobile'],
        ]);
        $events->register(self::TOKEN_REPLAY, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
        ]);
        $events->register(self::SESSION_REVOKED, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
            'operation' => [...array_column(SessionAdministrationOperation::cases(), 'value'),
                'sessions.protected_emergency_revoke', 'sessions.revoke_own'],
        ]);
        $events->register(self::SESSIONS_LOGGED_OUT_ALL, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
        ]);
        $recoveryPayload = [
            'account' => 'uuidv7',
            'flow' => 'uuidv7',
            'purpose' => array_column(AdministrativeRecoveryPurpose::cases(), 'value'),
        ];
        $events->register(self::RECOVERY_INITIATED, 'security', $recoveryPayload);
        $events->register(self::RECOVERY_COMPLETED, 'security', $recoveryPayload);
    }
}
