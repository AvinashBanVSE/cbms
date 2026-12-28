<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Security\SecurityEventContracts;
use App\Application\Security\SecurityNotificationEventCatalog;
use InvalidArgumentException;
use Tests\TestCase;

final class SecurityNotificationEventCatalogTest extends TestCase
{
    public function test_security_catalog_covers_committed_group04_event_contracts_without_secret_fields(): void
    {
        $definitions = SecurityNotificationEventCatalog::definitions();

        self::assertCount(11, $definitions);
        foreach ([
            SecurityEventContracts::LOGIN_SUCCEEDED, SecurityEventContracts::TOKEN_REPLAY,
            SecurityEventContracts::SESSION_REVOKED, SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL,
            SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS, SecurityEventContracts::SESSION_LOGGED_OUT,
            SecurityEventContracts::PASSWORD_CHANGED, SecurityEventContracts::AUTHENTICATOR_CHANGED,
            SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED, SecurityEventContracts::RECOVERY_INITIATED,
            SecurityEventContracts::RECOVERY_COMPLETED,
        ] as $code) {
            self::assertArrayHasKey($code, $definitions);
            $contract = $definitions[$code]['contract'];
            self::assertSame('security', $contract->source);
            self::assertSame(['account.security'], $contract->purposes);
            self::assertSame(['security.account_owner'], $contract->recipientCapabilities);
            $contract->validateOccurrence('account.security', [
                'type' => $contract->contexts[0], 'reference' => 'security-reference-1',
            ], self::payloadFor($code));
        }
    }

    public function test_security_catalog_rejects_protected_payload_keys(): void
    {
        $contract = SecurityNotificationEventCatalog::definitions()[SecurityEventContracts::LOGIN_SUCCEEDED]['contract'];

        try {
            $contract->validateOccurrence('account.security', [
                'type' => 'security.session', 'reference' => 'security-reference-1',
            ], [...self::payloadFor(SecurityEventContracts::LOGIN_SUCCEEDED), 'token' => 'not allowed']);
            self::fail('A security event accepted a protected payload key.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event occurrence payload is unavailable.', $exception->getMessage());
        }
    }

    /** @return array<string,mixed> */
    private static function payloadFor(string $code): array
    {
        return match ($code) {
            SecurityEventContracts::LOGIN_SUCCEEDED => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'session' => '00000000-0000-0000-0000-000000000002', 'client' => 'web',
            ],
            SecurityEventContracts::SESSION_REVOKED => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'session' => '00000000-0000-0000-0000-000000000002', 'operation' => 'sessions.revoke_own',
            ],
            SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL, SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'session' => '00000000-0000-0000-0000-000000000002', 'targets' => ['session-1'],
            ],
            SecurityEventContracts::PASSWORD_CHANGED => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'flow' => '00000000-0000-0000-0000-000000000003', 'operation' => 'password_change',
            ],
            SecurityEventContracts::AUTHENTICATOR_CHANGED => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'flow' => '00000000-0000-0000-0000-000000000003', 'operation' => 'enrolled',
            ],
            SecurityEventContracts::RECOVERY_INITIATED, SecurityEventContracts::RECOVERY_COMPLETED => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'flow' => '00000000-0000-0000-0000-000000000003', 'purpose' => 'administrative_recovery',
            ],
            default => [
                'account' => '00000000-0000-0000-0000-000000000001',
                'session' => '00000000-0000-0000-0000-000000000002',
            ],
        };
    }
}
