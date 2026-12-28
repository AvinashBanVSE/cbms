<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportResolutionAutoCloser;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupportResolutionAutoCloserTest extends TestCase
{
    use DatabaseTransactions;

    public function test_due_unchanged_resolution_closes_through_the_canonical_ledger(): void
    {
        [$ticket, $actor, $resolvedAt] = $this->resolvedTicket('SUP-AUTO-CLOSE-001');

        $revision = (new SupportResolutionAutoCloser())->closeIfDue(
            $ticket, $resolvedAt->addDays(7), $actor, 'close due support resolution',
        );

        self::assertSame(3, $revision);
        self::assertSame(SupportTicketState::Closed->value,
            DB::table('support_tickets')->where('id', $ticket->value)->value('state'));
        self::assertSame(SupportTicketState::Closed->value,
            DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->orderByDesc('revision')->value('to_state'));
    }

    public function test_early_or_reopened_resolution_is_not_closed(): void
    {
        [$ticket, $actor, $resolvedAt] = $this->resolvedTicket('SUP-AUTO-CLOSE-002');
        $closer = new SupportResolutionAutoCloser();

        self::assertNull($closer->closeIfDue($ticket, $resolvedAt->addDays(6), $actor,
            'do not close early'));
        DB::table('support_tickets')->where('id', $ticket->value)->update([
            'state' => SupportTicketState::InProgress->value, 'revision' => 3,
        ]);
        DB::table('support_ticket_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 3,
            'from_state' => SupportTicketState::Resolved->value, 'to_state' => SupportTicketState::InProgress->value,
            'actor_reference' => $actor->value, 'reason' => 'reopen after customer objection', 'snapshot' => '{}',
            'recorded_at' => $resolvedAt->addDays(6),
        ]);

        self::assertNull($closer->closeIfDue($ticket, $resolvedAt->addDays(8), $actor,
            'do not close reopened ticket'));
        self::assertSame(SupportTicketState::InProgress->value,
            DB::table('support_tickets')->where('id', $ticket->value)->value('state'));
    }

    /** @return array{0:CanonicalIdentifier,1:CanonicalIdentifier,2:CarbonImmutable} */
    private function resolvedTicket(string $reference): array
    {
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $resolvedAt = CarbonImmutable::parse('2027-01-01T10:00:00Z');
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => $reference, 'ticket_type' => 'service_request',
            'subject' => 'Automatic closure', 'description' => 'Automatic closure description',
            'requester_reference' => 'requester-reference', 'account_context_reference' => 'account-context',
            'scope_reference' => 'support-scope', 'affected_entity_reference' => 'affected-entity',
            'original_provider_reference' => 'provider-reference', 'current_provider_reference' => 'provider-reference',
            'state' => SupportTicketState::Resolved->value, 'revision' => 2,
            'idempotency_key' => 'support-auto-close-'.$reference, 'actor_reference' => $actor->value,
            'reason' => 'record resolved support ticket', 'created_at' => $resolvedAt->subDay(),
            'updated_at' => $resolvedAt,
        ]);
        DB::table('support_ticket_history')->insert([
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 1,
                'from_state' => null, 'to_state' => SupportTicketState::Submitted->value,
                'actor_reference' => $actor->value, 'reason' => 'record submitted support ticket', 'snapshot' => '{}',
                'recorded_at' => $resolvedAt->subDay()],
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 2,
                'from_state' => SupportTicketState::InProgress->value, 'to_state' => SupportTicketState::Resolved->value,
                'actor_reference' => $actor->value, 'reason' => 'record resolved support ticket', 'snapshot' => '{}',
                'recorded_at' => $resolvedAt],
        ]);

        return [$ticket, $actor, $resolvedAt];
    }
}
