<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Communication\NotificationEventDefinitionContract;

/** Draft provider-neutral notification contracts for committed Group 04 security events. */
final class SecurityNotificationEventCatalog
{
    /** @return array<string,array{friendly_name:string,description:string,contract:NotificationEventDefinitionContract}> */
    public static function definitions(): array
    {
        return [
            SecurityEventContracts::LOGIN_SUCCEEDED => self::definition(
                'Successful security login', 'A normal session was committed after successful authentication.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                    'client' => self::field('enum', 'normal'),
                ], [], ['client'],
            ),
            SecurityEventContracts::TOKEN_REPLAY => self::definition(
                'Security token replay', 'A replayed token credential was detected and the affected security state was committed.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                ], [], [], classification: 'sensitive',
            ),
            SecurityEventContracts::SESSION_REVOKED => self::definition(
                'Security session revoked', 'A session revocation outcome was committed.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                    'operation' => self::field('enum', 'normal'),
                ], ['operation'], ['session', 'operation'],
            ),
            SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL => self::definition(
                'All security sessions logged out', 'All eligible normal sessions were committed as logged out.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                    'targets' => self::field('collection', 'sensitive'),
                ], [], ['session', 'targets'],
            ),
            SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS => self::definition(
                'Other security sessions logged out', 'Eligible other normal sessions were committed as logged out.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                    'targets' => self::field('collection', 'sensitive'),
                ], [], ['session', 'targets'],
            ),
            SecurityEventContracts::SESSION_LOGGED_OUT => self::definition(
                'Security session logged out', 'A normal session reached its committed logged-out outcome.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                ], [], ['session'],
            ),
            SecurityEventContracts::PASSWORD_CHANGED => self::definition(
                'Security password changed', 'A password change outcome was committed by an authorized credential flow.', 'security.account', 'security.credential', [
                    'account' => self::field('uuid', 'sensitive'), 'flow' => self::field('uuid', 'sensitive'),
                    'operation' => self::field('enum', 'normal'),
                ], ['operation'], ['flow', 'operation'],
            ),
            SecurityEventContracts::AUTHENTICATOR_CHANGED => self::definition(
                'Security authenticator changed', 'An authenticator lifecycle outcome was committed.', 'security.account', 'security.credential', [
                    'account' => self::field('uuid', 'sensitive'), 'flow' => self::field('uuid', 'sensitive'),
                    'operation' => self::field('enum', 'normal'),
                ], ['operation'], ['flow', 'operation'],
            ),
            SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED => self::definition(
                'Suspicious security session reported', 'A suspicious session report was committed without granting broader authority.', 'security.session', 'security.session', [
                    'account' => self::field('uuid', 'sensitive'), 'session' => self::field('uuid', 'sensitive'),
                ], [], ['session'],
            ),
            SecurityEventContracts::RECOVERY_INITIATED => self::definition(
                'Security recovery initiated', 'A security recovery flow was committed as initiated.', 'security.account', 'security.recovery', [
                    'account' => self::field('uuid', 'sensitive'), 'flow' => self::field('uuid', 'sensitive'),
                    'purpose' => self::field('enum', 'normal'),
                ], ['purpose'], ['flow', 'purpose'],
            ),
            SecurityEventContracts::RECOVERY_COMPLETED => self::definition(
                'Security recovery completed', 'A security recovery flow was committed as completed.', 'security.account', 'security.recovery', [
                    'account' => self::field('uuid', 'sensitive'), 'flow' => self::field('uuid', 'sensitive'),
                    'purpose' => self::field('enum', 'normal'),
                ], ['purpose'], ['flow', 'purpose'],
            ),
        ];
    }

    /** @param array<string,array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool}> $fields
     * @param  list<string>  $conditionFields
     * @param  list<string>  $templateFields
     * @return array{friendly_name:string,description:string,contract:NotificationEventDefinitionContract}
     */
    private static function definition(string $friendlyName, string $description, string $context, string $producer,
        array $fields, array $conditionFields, array $templateFields, string $classification = 'sensitive'): array
    {
        return [
            'friendly_name' => $friendlyName,
            'description' => $description,
            'contract' => new NotificationEventDefinitionContract(
                'security', $producer, [$context], $fields, $conditionFields,
                ['security.account_owner'], $templateFields, ['security.notification'], ['account.security'],
                $classification, [
                    'security.account_owner' => [
                        'selector_family' => 'specific_user', 'context' => $context,
                        'purpose' => 'account.security', 'eligibility' => 'current verified account holder',
                        'data_access' => 'safe current security projection', 'event_time_basis' => 'current_authorized',
                    ],
                ],
            ),
        ];
    }

    /** @return array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool} */
    private static function field(string $type, string $classification): array
    {
        return [
            'type' => $type, 'classification' => $classification, 'source' => 'security',
            'allowed_purposes' => ['account.security'], 'required' => true,
        ];
    }
}
