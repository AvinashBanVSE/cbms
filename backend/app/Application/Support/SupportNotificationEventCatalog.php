<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Communication\NotificationEventDefinitionContract;

/** Canonical provider-neutral Support notification contracts; definitions remain Draft until explicitly registered and reviewed. */
final class SupportNotificationEventCatalog
{
    /** @return array<string,array{friendly_name:string,description:string,contract:NotificationEventDefinitionContract}> */
    public static function definitions(): array
    {
        return [
            'support.ticket.submitted' => self::definition(
                'Support ticket submitted', 'A support ticket was submitted.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state'],
            ),
            'support.ticket.assignment.changed' => self::definition(
                'Support ticket assignment changed', 'The authorized support responsibility changed.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'assignment_reference' => self::field('reference', 'sensitive'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], [], ['ticket_reference', 'assignment_reference'],
            ),
            'support.ticket.awaiting_customer' => self::definition(
                'Support ticket awaiting customer', 'A support ticket is waiting for an eligible customer response.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state'],
            ),
            'support.ticket.resolved' => self::definition(
                'Support ticket resolved', 'A support ticket reached its resolved state.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state'],
            ),
            'support.ticket.reopened' => self::definition(
                'Support ticket reopened', 'A support ticket was reopened on eligible evidence.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state'],
            ),
            'support.major_incident.updated' => self::definition(
                'Support major incident updated', 'A sanitized major-incident update is available to eligible recipients.', 'support.major_incident', [
                    'incident_reference' => self::field('reference', 'sensitive'),
                    'severity' => self::field('enum', 'normal'),
                    'state' => self::field('enum', 'normal'),
                    'affected_scope_reference' => self::field('reference', 'sensitive'),
                    'sanitized_update' => self::field('text', 'normal'),
                ], ['severity', 'state'], ['incident_reference', 'state', 'sanitized_update'],
            ),
            'support.feedback.requested' => self::definition(
                'Support feedback requested', 'A closed support ticket is eligible for one customer feedback record.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'close_revision' => self::field('integer', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], [], ['ticket_reference', 'close_revision'],
            ),
        ];
    }

    /** @return array{friendly_name:string,description:string,contract:NotificationEventDefinitionContract} */
    private static function definition(string $friendlyName, string $description, string $context,
        array $fields, array $conditionFields, array $templateFields): array
    {
        return [
            'friendly_name' => $friendlyName,
            'description' => $description,
            'contract' => new NotificationEventDefinitionContract(
                'support', 'support.ticket', [$context], $fields, $conditionFields,
                ['support.requester'], $templateFields, ['support.notification'], ['support.communication'],
                'sensitive', [
                    'support.requester' => [
                        'selector_family' => 'support', 'context' => $context,
                        'purpose' => 'support.communication', 'eligibility' => 'current authorized ticket participant',
                        'data_access' => 'safe current support projection', 'event_time_basis' => 'occurred_at',
                    ],
                ],
            ),
        ];
    }

    /** @return array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool} */
    private static function field(string $type, string $classification): array
    {
        return [
            'type' => $type, 'classification' => $classification, 'source' => 'support',
            'allowed_purposes' => ['support.communication'], 'required' => true,
        ];
    }
}
