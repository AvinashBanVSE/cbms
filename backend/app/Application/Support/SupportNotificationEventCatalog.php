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
            'support.ticket.customer_reply' => self::definition(
                'Support customer reply', 'An eligible customer reply was recorded on a support ticket.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'message_reference' => self::field('reference', 'sensitive'),
                    'conversation_revision' => self::field('integer', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], [], ['ticket_reference', 'message_reference', 'conversation_revision'],
                [], ['support.notification'], ['support.communication'],
            ),
            'support.ticket.agent_reply' => self::definition(
                'Support agent reply', 'An authorized support agent reply was recorded on a support ticket.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'message_reference' => self::field('reference', 'sensitive'),
                    'conversation_revision' => self::field('integer', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], [], ['ticket_reference', 'message_reference', 'conversation_revision'],
                [], ['support.notification'], ['support.communication'],
            ),
            'support.ticket.escalation' => self::definition(
                'Support ticket escalation', 'An authorized escalation was recorded for a support ticket.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'escalation_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'escalation_reference', 'state'],
                [], ['support.notification'], ['support.communication'],
            ),
            'support.ticket.request_decision' => self::definition(
                'Support request decision', 'An authorized support request decision was recorded for a ticket.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'request_reference' => self::field('reference', 'sensitive'),
                    'decision' => self::field('enum', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['decision'], ['ticket_reference', 'request_reference', 'decision'],
                [], ['support.notification'], ['support.communication'],
            ),
            'support.ticket.sla_warning' => self::definition(
                'Support ticket SLA warning', 'A configured support SLA warning threshold was reached.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'sla_metric' => self::field('enum', 'normal'),
                    'threshold' => self::field('decimal', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['sla_metric', 'threshold'], ['ticket_reference', 'sla_metric', 'threshold'],
            ),
            'support.ticket.sla_breach' => self::definition(
                'Support ticket SLA breach', 'A configured support SLA breach was recorded.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'sla_metric' => self::field('enum', 'normal'),
                    'breached_at' => self::field('datetime', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['sla_metric', 'breached_at'], ['ticket_reference', 'sla_metric', 'breached_at'],
            ),
            'support.ticket.closed' => self::definition(
                'Support ticket closed', 'A support ticket reached its terminal closed state.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'close_revision' => self::field('integer', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state', 'close_revision'],
            ),
            'support.ticket.cancelled' => self::definition(
                'Support ticket cancelled', 'A support ticket was cancelled with an authorized outcome.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'close_revision' => self::field('integer', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state', 'close_revision'],
            ),
            'support.ticket.rejected' => self::definition(
                'Support ticket rejected', 'A support ticket was rejected with an authorized safe explanation.', 'support.ticket', [
                    'ticket_reference' => self::field('reference', 'sensitive'),
                    'state' => self::field('enum', 'normal'),
                    'rejection_revision' => self::field('integer', 'normal'),
                    'support_scope_reference' => self::field('reference', 'sensitive'),
                ], ['state'], ['ticket_reference', 'state', 'rejection_revision'],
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

    /** @param array<string,array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool}> $fields
     * @param  list<string>  $conditionFields
     * @param  list<string>  $templateFields
     * @param  list<string>  $recipientCapabilities
     * @param  list<string>  $consumers
     * @param  list<string>  $purposes
     * @return array{friendly_name:string,description:string,contract:NotificationEventDefinitionContract}
     */
    private static function definition(string $friendlyName, string $description, string $context,
        array $fields, array $conditionFields, array $templateFields,
        array $recipientCapabilities = ['support.requester'],
        array $consumers = ['support.notification'],
        array $purposes = ['support.communication']): array
    {
        $recipientCapabilityInventory = $recipientCapabilities === ['support.requester'] ? [
            'support.requester' => [
                'selector_family' => 'support', 'context' => $context,
                'purpose' => $purposes[0], 'eligibility' => 'current authorized ticket participant',
                'data_access' => 'safe current support projection', 'event_time_basis' => 'occurred_at',
            ],
        ] : [];

        return [
            'friendly_name' => $friendlyName,
            'description' => $description,
            'contract' => new NotificationEventDefinitionContract(
                'support', 'support.ticket', [$context], $fields, $conditionFields,
                $recipientCapabilities, $templateFields, $consumers, $purposes,
                'sensitive', $recipientCapabilityInventory,
            ),
        ];
    }

    /** @return array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool} */
    private static function field(string $type, string $classification, string $purpose = 'support.communication'): array
    {
        return [
            'type' => $type, 'classification' => $classification, 'source' => 'support',
            'allowed_purposes' => [$purpose], 'required' => true,
        ];
    }
}
