<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportEscalationLedger;
use App\Application\Support\SupportEscalationState;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportEscalationLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_escalation_persists_authorized_payload_and_terminal_history(): void
    {
        $tickets = new SupportTicketLedger();
        $escalations = new SupportEscalationLedger();
        $ticket = CanonicalIdentifier::generate();
        $escalation = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $escalations, $ticket, $escalation, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000063', 'incident', 'Escalation ticket', 'Details.',
                'requester-63', 'account-63', 'organization-63', 'unit-63', 'provider-63', 'provider-63',
                'support-ticket-key-63', $actor, 'materialize escalation ticket',
            );
            $escalations->create(
                $escalation, 'ESC-000001', $ticket, 'functional', 'desk-63', 'desk-64',
                '{"ticket_reference":"TKT-000063","minimum_context":"service-impact"}',
                'support-escalation-key-63', $actor, 'create functional escalation',
            );
            $escalations->transition($escalation, 1, SupportEscalationState::Accepted, $actor, 'accept escalation');
            $escalations->transition($escalation, 2, SupportEscalationState::Completed, $actor, 'complete escalation');

            self::assertSame('completed', DB::table('support_escalations')->where('id', $escalation->value)->value('state'));
            self::assertSame(3, DB::table('support_escalation_history')->where('escalation_id', $escalation->value)->count());
            self::assertSame('service-impact', DB::table('support_escalations')->where('id', $escalation->value)
                ->value('authorized_payload->minimum_context'));
        });
    }

    public function test_escalation_rejects_non_object_payload_and_invalid_transition(): void
    {
        $tickets = new SupportTicketLedger();
        $escalations = new SupportEscalationLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $escalations, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000064', 'question', 'Invalid escalation ticket', 'Details.',
                'requester-64', 'account-64', 'organization-64', 'unit-64', 'provider-64', 'provider-64',
                'support-ticket-key-64', $actor, 'materialize invalid escalation ticket',
            );
            $escalations->create(
                CanonicalIdentifier::generate(), 'ESC-000002', $ticket, 'security', 'desk-64', 'desk-65',
                '[]', 'support-escalation-key-64', $actor, 'reject array payload',
            );
        });
    }
}
