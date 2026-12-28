<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportMetricsReader;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportMetricsReaderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_snapshot_uses_persisted_scope_ledgers_and_keeps_unknown_sla_out_of_compliance(): void
    {
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $from = CarbonImmutable::parse('2027-01-01T00:00:00Z');
        $to = CarbonImmutable::parse('2027-01-02T00:00:00Z');
        $this->ticket($first, 'complaint', 'in_progress', '2027-01-01T04:00:00Z', 'TKT-METRICS-1', $actor);
        $this->ticket($second, 'question', 'closed', '2027-01-01T05:00:00Z', 'TKT-METRICS-2', $actor);
        DB::table('support_ticket_history')->insert([
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $first->value, 'revision' => 1,
                'from_state' => 'resolved', 'to_state' => 'in_progress', 'actor_reference' => $actor->value,
                'reason' => 'resume after customer objection', 'snapshot' => '{}', 'recorded_at' => '2027-01-01T06:00:00Z'],
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $second->value, 'revision' => 1,
                'from_state' => 'in_progress', 'to_state' => 'resolved', 'actor_reference' => $actor->value,
                'reason' => 'record resolution', 'snapshot' => '{}', 'recorded_at' => '2027-01-01T06:00:00Z'],
        ]);
        DB::table('support_ticket_sla_measurements')->insert([
            $this->sla($first, 'resolution', 'met', 120),
            $this->sla($second, 'resolution', 'breached', 240),
            $this->sla($first, 'first_meaningful_response', 'unknown', null),
        ]);
        DB::table('support_escalations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'escalation_reference' => 'ESC-METRICS-1',
            'source_ticket_id' => $first->value, 'purpose' => 'functional', 'sender_reference' => 'desk-a',
            'receiving_desk_reference' => 'desk-b', 'authorized_payload' => '{}', 'state' => 'pending',
            'revision' => 1, 'idempotency_key' => 'escalation-metrics-1', 'actor_reference' => $actor->value,
            'reason' => 'measure escalation rate', 'created_at' => '2027-01-01T07:00:00Z',
            'updated_at' => '2027-01-01T07:00:00Z',
        ]);
        DB::table('support_ticket_feedback')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $second->value, 'ticket_revision' => 1,
            'respondent_reference' => CanonicalIdentifier::generate()->value, 'rating' => 4, 'comment' => null,
            'idempotency_key' => 'feedback-metrics-1', 'actor_reference' => $actor->value,
            'reason' => 'measure satisfaction', 'created_at' => '2027-01-01T08:00:00Z',
        ]);

        $snapshot = (new SupportMetricsReader())->snapshot('support-scope-metrics', $from, $to);

        self::assertSame(2, $snapshot['tickets']['submitted']);
        self::assertSame(1, $snapshot['tickets']['terminal']);
        self::assertSame(1, $snapshot['tickets']['complaints']);
        self::assertSame(1, $snapshot['backlog']['open_count']);
        self::assertSame(2, $snapshot['sla']['resolution']['measured']);
        self::assertSame(50.0, $snapshot['sla']['resolution']['compliance_percent']);
        self::assertSame(1, $snapshot['sla']['first_meaningful_response']['unknown']);
        self::assertNull($snapshot['sla']['first_meaningful_response']['compliance_percent']);
        self::assertSame(1, $snapshot['first_response']['unknown']);
        self::assertSame(1, $snapshot['mean_resolution']['measured']);
        self::assertSame(240.0, $snapshot['mean_resolution']['mean_elapsed_seconds']);
        self::assertSame(1, $snapshot['reopen_rate']['numerator']);
        self::assertSame(1, $snapshot['reopen_rate']['denominator']);
        self::assertSame(50.0, $snapshot['escalation_rate']['percent']);
        self::assertSame(4.0, $snapshot['satisfaction']['average_rating']);
    }

    public function test_snapshot_rejects_an_empty_or_reversed_window(): void
    {
        $reader = new SupportMetricsReader();
        $from = CarbonImmutable::parse('2027-01-02T00:00:00Z');

        $this->expectException(InvalidArgumentException::class);
        $reader->snapshot('support-scope-metrics', $from, $from);
    }

    public function test_backlog_uses_ticket_state_at_the_window_cutoff(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => 'TKT-METRICS-HISTORICAL', 'ticket_type' => 'question',
            'subject' => 'Historical backlog ticket', 'description' => 'Historical backlog fixture',
            'requester_reference' => 'requester-historical', 'account_context_reference' => 'account-historical',
            'scope_reference' => 'support-scope-historical', 'affected_entity_reference' => 'entity-historical',
            'original_provider_reference' => 'provider-historical', 'current_provider_reference' => 'provider-historical',
            'state' => 'closed', 'revision' => 2, 'idempotency_key' => 'ticket-metrics-historical',
            'actor_reference' => $actor->value, 'reason' => 'record historical ticket',
            'created_at' => '2027-01-01T04:00:00Z', 'updated_at' => '2027-01-03T04:00:00Z',
        ]);
        DB::table('support_ticket_history')->insert([
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 1,
                'from_state' => null, 'to_state' => 'submitted', 'actor_reference' => $actor->value,
                'reason' => 'submit historical ticket', 'snapshot' => '{}', 'recorded_at' => '2027-01-01T04:00:00Z'],
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 2,
                'from_state' => 'in_progress', 'to_state' => 'closed', 'actor_reference' => $actor->value,
                'reason' => 'close historical ticket', 'snapshot' => '{}', 'recorded_at' => '2027-01-03T04:00:00Z'],
        ]);

        $snapshot = (new SupportMetricsReader())->snapshot(
            'support-scope-historical', CarbonImmutable::parse('2027-01-01T00:00:00Z'),
            CarbonImmutable::parse('2027-01-02T00:00:00Z'),
        );

        self::assertSame(1, $snapshot['backlog']['open_count']);
    }

    public function test_terminal_count_uses_ticket_state_at_the_window_cutoff(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => 'TKT-METRICS-TERMINAL', 'ticket_type' => 'question',
            'subject' => 'Terminal cutoff ticket', 'description' => 'Terminal cutoff fixture',
            'requester_reference' => 'requester-terminal', 'account_context_reference' => 'account-terminal',
            'scope_reference' => 'support-scope-terminal', 'affected_entity_reference' => 'entity-terminal',
            'original_provider_reference' => 'provider-terminal', 'current_provider_reference' => 'provider-terminal',
            'state' => 'closed', 'revision' => 2, 'idempotency_key' => 'ticket-metrics-terminal',
            'actor_reference' => $actor->value, 'reason' => 'record terminal cutoff ticket',
            'created_at' => '2027-01-01T04:00:00Z', 'updated_at' => '2027-01-03T04:00:00Z',
        ]);
        DB::table('support_ticket_history')->insert([
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 1,
                'from_state' => null, 'to_state' => 'submitted', 'actor_reference' => $actor->value,
                'reason' => 'submit terminal cutoff ticket', 'snapshot' => '{}', 'recorded_at' => '2027-01-01T04:00:00Z'],
            ['id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 2,
                'from_state' => 'in_progress', 'to_state' => 'closed', 'actor_reference' => $actor->value,
                'reason' => 'close terminal cutoff ticket', 'snapshot' => '{}', 'recorded_at' => '2027-01-03T04:00:00Z'],
        ]);

        $snapshot = (new SupportMetricsReader())->snapshot(
            'support-scope-terminal', CarbonImmutable::parse('2027-01-01T00:00:00Z'),
            CarbonImmutable::parse('2027-01-02T00:00:00Z'),
        );

        self::assertSame(0, $snapshot['tickets']['terminal']);
    }

    public function test_metrics_disclose_missing_cutoff_state_without_using_current_state(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => 'TKT-METRICS-UNKNOWN', 'ticket_type' => 'question',
            'subject' => 'Unknown cutoff ticket', 'description' => 'Unknown cutoff fixture',
            'requester_reference' => 'requester-unknown', 'account_context_reference' => 'account-unknown',
            'scope_reference' => 'support-scope-unknown', 'affected_entity_reference' => 'entity-unknown',
            'original_provider_reference' => 'provider-unknown', 'current_provider_reference' => 'provider-unknown',
            'state' => 'closed', 'revision' => 2, 'idempotency_key' => 'ticket-metrics-unknown',
            'actor_reference' => $actor->value, 'reason' => 'record unknown cutoff ticket',
            'created_at' => '2027-01-01T04:00:00Z', 'updated_at' => '2027-01-03T04:00:00Z',
        ]);

        $snapshot = (new SupportMetricsReader())->snapshot(
            'support-scope-unknown', CarbonImmutable::parse('2027-01-01T00:00:00Z'),
            CarbonImmutable::parse('2027-01-02T00:00:00Z'),
        );

        self::assertSame(0, $snapshot['tickets']['terminal']);
        self::assertSame(1, $snapshot['tickets']['unknown_state']);
        self::assertSame(1, $snapshot['backlog']['open_count']);
        self::assertSame(1, $snapshot['backlog']['unknown_state_count']);
    }

    private function ticket(CanonicalIdentifier $ticket, string $type, string $state, string $createdAt,
        string $reference, CanonicalIdentifier $actor): void
    {
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => $reference, 'ticket_type' => $type,
            'subject' => 'Metrics ticket', 'description' => 'Metrics fixture', 'requester_reference' => 'requester-metrics',
            'account_context_reference' => 'account-metrics', 'scope_reference' => 'support-scope-metrics',
            'affected_entity_reference' => 'entity-metrics', 'original_provider_reference' => 'provider-metrics',
            'current_provider_reference' => 'provider-metrics', 'state' => $state, 'revision' => 1,
            'idempotency_key' => 'ticket-metrics-'.$reference, 'actor_reference' => $actor->value,
            'reason' => 'create metrics fixture', 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    /** @return array<string,mixed> */
    private function sla(CanonicalIdentifier $ticket, string $cycle, string $outcome, ?int $elapsed): array
    {
        return [
            'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'ticket_revision' => 1,
            'cycle_reference' => 'cycle-'.$cycle.'-'.$ticket->value, 'cycle_type' => $cycle, 'outcome' => $outcome,
            'policy_reference' => 'policy-metrics', 'policy_version' => '1', 'calendar_reference' => 'calendar-metrics',
            'calendar_version' => '1', 'calendar_timezone' => 'Asia/Kolkata',
            'event_at' => '2027-01-01T09:00:00Z', 'elapsed_seconds' => $elapsed,
            'idempotency_key' => 'sla-'.$cycle.'-'.$outcome.'-'.$ticket->value,
            'actor_reference' => 'system-metrics', 'reason' => 'measure support metrics',
        ];
    }
}
