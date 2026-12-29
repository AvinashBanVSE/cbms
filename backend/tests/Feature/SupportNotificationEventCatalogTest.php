<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportNotificationEventCatalog;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportNotificationEventCatalogTest extends TestCase
{
    public function test_support_catalog_contains_canonical_provider_neutral_events(): void
    {
        $definitions = SupportNotificationEventCatalog::definitions();

        self::assertCount(16, $definitions);
        self::assertArrayHasKey('support.ticket.submitted', $definitions);
        self::assertArrayHasKey('support.ticket.customer_reply', $definitions);
        self::assertArrayHasKey('support.ticket.agent_reply', $definitions);
        self::assertArrayHasKey('support.ticket.escalation', $definitions);
        self::assertArrayHasKey('support.ticket.request_decision', $definitions);
        self::assertArrayHasKey('support.ticket.sla_warning', $definitions);
        self::assertArrayHasKey('support.ticket.sla_breach', $definitions);
        self::assertArrayHasKey('support.ticket.closed', $definitions);
        self::assertArrayHasKey('support.ticket.cancelled', $definitions);
        self::assertArrayHasKey('support.ticket.rejected', $definitions);
        self::assertArrayHasKey('support.major_incident.updated', $definitions);
        self::assertArrayHasKey('support.feedback.requested', $definitions);

        foreach ($definitions as $code => $definition) {
            $contract = $definition['contract'];
            self::assertSame('support', $contract->source);
            self::assertSame(['support.communication'], $contract->purposes);
            $contract->validateOccurrence('support.communication', [
                'type' => $contract->contexts[0], 'reference' => 'support-reference-1',
            ], self::payloadFor($code));
        }

        self::assertSame([], $definitions['support.ticket.customer_reply']['contract']->recipientCapabilities);
        self::assertSame([], $definitions['support.ticket.agent_reply']['contract']->recipientCapabilities);
        self::assertSame([], $definitions['support.ticket.escalation']['contract']->recipientCapabilities);
        self::assertSame([], $definitions['support.ticket.request_decision']['contract']->recipientCapabilities);
    }

    public function test_support_catalog_rejects_wrong_context_and_secret_payloads(): void
    {
        $contract = SupportNotificationEventCatalog::definitions()['support.ticket.submitted']['contract'];

        try {
            $contract->validateOccurrence('support.communication', [
                'type' => 'other.context', 'reference' => 'support-reference-1',
            ], self::payloadFor('support.ticket.submitted'));
            self::fail('A support event accepted an unrelated context.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event occurrence context is unavailable.', $exception->getMessage());
        }

        try {
            $contract->validateOccurrence('support.communication', [
                'type' => 'support.ticket', 'reference' => 'support-reference-1',
            ], [...self::payloadFor('support.ticket.submitted'), 'password' => 'not allowed']);
            self::fail('A support event accepted a protected payload key.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event occurrence payload is unavailable.', $exception->getMessage());
        }
    }

    /** @return array<string,string|int> */
    private static function payloadFor(string $code): array
    {
        return match ($code) {
            'support.ticket.assignment.changed' => [
                'ticket_reference' => 'TKT-000001', 'assignment_reference' => 'assignment-1',
                'support_scope_reference' => 'provider-scope-1',
            ],
            'support.major_incident.updated' => [
                'incident_reference' => 'INC-000001', 'severity' => 'P1', 'state' => 'investigating',
                'affected_scope_reference' => 'service-scope-1', 'sanitized_update' => 'Investigation continues.',
            ],
            'support.feedback.requested' => [
                'ticket_reference' => 'TKT-000001', 'close_revision' => 4,
                'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.customer_reply', 'support.ticket.agent_reply' => [
                'ticket_reference' => 'TKT-000001', 'message_reference' => 'message-1',
                'conversation_revision' => 4, 'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.escalation' => [
                'ticket_reference' => 'TKT-000001', 'escalation_reference' => 'ESC-000001',
                'state' => 'pending', 'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.request_decision' => [
                'ticket_reference' => 'TKT-000001', 'request_reference' => 'REQ-000001',
                'decision' => 'accepted', 'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.sla_warning' => [
                'ticket_reference' => 'TKT-000001', 'sla_metric' => 'resolution',
                'threshold' => '0.75', 'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.sla_breach' => [
                'ticket_reference' => 'TKT-000001', 'sla_metric' => 'resolution',
                'breached_at' => '2026-12-30T12:00:00+05:30', 'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.closed', 'support.ticket.cancelled' => [
                'ticket_reference' => 'TKT-000001', 'state' => 'closed', 'close_revision' => 4,
                'support_scope_reference' => 'provider-scope-1',
            ],
            'support.ticket.rejected' => [
                'ticket_reference' => 'TKT-000001', 'state' => 'rejected', 'rejection_revision' => 4,
                'support_scope_reference' => 'provider-scope-1',
            ],
            default => [
                'ticket_reference' => 'TKT-000001', 'state' => 'submitted',
                'support_scope_reference' => 'provider-scope-1',
            ],
        };
    }
}
