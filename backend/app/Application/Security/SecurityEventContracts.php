<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Communication\RecoveryNoticeAttemptOutcome;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Application\Execution\EventRegistry;

/** Exact payload boundaries for the currently registered security events; these grants no disclosure or dispatch authority. */
final class SecurityEventContracts
{
    public const LOGIN_SUCCEEDED = 'security.login_succeeded';

    public const TOKEN_REPLAY = 'security.token_replay';

    public const SESSIONS_LOGGED_OUT_ALL = 'security.sessions_logged_out_all';

    public const SESSIONS_LOGGED_OUT_OTHERS = 'security.sessions_logged_out_others';

    public const SESSION_LOGGED_OUT = 'security.session_logged_out';

    public const PASSWORD_CHANGED = 'security.password_changed';

    public const AUTHENTICATOR_CHANGED = 'security.authenticator_changed';

    public const SESSION_REVOKED = 'security.session_revoked';

    public const SUSPICIOUS_SESSION_REPORTED = 'security.suspicious_session_reported';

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
                'sessions.protected_emergency_revoke', 'sessions.revoke_own', 'sessions.report_suspicious'],
        ]);
        $events->register(self::SUSPICIOUS_SESSION_REPORTED, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
        ]);
        $events->register(self::SESSIONS_LOGGED_OUT_ALL, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
            'targets' => 'uuidv7_list',
        ]);
        $events->register(self::SESSIONS_LOGGED_OUT_OTHERS, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
            'targets' => 'uuidv7_list',
        ]);
        $events->register(self::SESSION_LOGGED_OUT, 'security', [
            'account' => 'uuidv7',
            'session' => 'uuidv7',
        ]);
        $events->register(self::PASSWORD_CHANGED, 'security', [
            'account' => 'uuidv7',
            'flow' => 'uuidv7',
            'operation' => ['initial_setup', 'password_change', 'self_recovery', 'administrative_recovery'],
        ]);
        $events->register(self::AUTHENTICATOR_CHANGED, 'security', [
            'account' => 'uuidv7',
            'flow' => 'uuidv7',
            'operation' => ['enrolled', 'replaced', 'recovered', 'disabled'],
        ]);
        $recoveryPayload = [
            'account' => 'uuidv7',
            'flow' => 'uuidv7',
            'purpose' => array_column(AdministrativeRecoveryPurpose::cases(), 'value'),
        ];
        $events->register(self::RECOVERY_INITIATED, 'security', $recoveryPayload);
        $events->register(self::RECOVERY_COMPLETED, 'security', $recoveryPayload);
        $events->register(RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT, 'security', [
            'account' => 'uuidv7',
            'intent' => 'uuidv7',
        ]);
        $events->register(RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT, 'security', [
            'account' => 'uuidv7',
            'intent' => 'uuidv7',
            'attempt' => 'uuidv7',
            'outcome' => array_column(RecoveryNoticeAttemptOutcome::cases(), 'value'),
        ]);
    }
}
