<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportResolutionReminderCandidateReader;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupportResolutionReminderCandidateReaderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_due_reminders_bind_to_the_current_resolution_cycle_and_are_idempotency_aware(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $resolutionAt = CarbonImmutable::parse('2027-01-01T10:00:00Z');
        $actor = CanonicalIdentifier::generate();
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => 'SUP-REMINDER-001', 'ticket_type' => 'service_request',
            'subject' => 'Reminder candidate', 'description' => 'Reminder candidate description',
            'requester_reference' => 'requester-reference', 'account_context_reference' => 'account-context',
            'scope_reference' => 'support-scope', 'affected_entity_reference' => 'affected-entity',
            'original_provider_reference' => 'provider-reference', 'current_provider_reference' => 'provider-reference',
            'state' => 'resolved', 'revision' => 2, 'idempotency_key' => 'support-reminder-ticket',
            'actor_reference' => $actor->value, 'reason' => 'record resolved support ticket',
            'created_at' => $resolutionAt->subDay(), 'updated_at' => $resolutionAt,
        ]);
        DB::table('support_ticket_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 1,
            'from_state' => null, 'to_state' => 'submitted', 'actor_reference' => $actor->value,
            'reason' => 'record submitted support ticket', 'snapshot' => '{}',
            'recorded_at' => $resolutionAt->subDay(),
        ]);
        DB::table('support_ticket_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 2,
            'from_state' => 'in_progress', 'to_state' => 'resolved', 'actor_reference' => $actor->value,
            'reason' => 'record resolved support ticket', 'snapshot' => '{}',
            'recorded_at' => $resolutionAt,
        ]);
        DB::table('communication_notification_schedule_occurrences')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'policy_version_id' => CanonicalIdentifier::generate()->value,
            'idempotency_key' => 'support_resolution_reminder_'.$ticket->value.'_2_3',
            'scheduled_for' => $resolutionAt->addDays(3), 'eligible_from' => $resolutionAt->addDays(3),
            'valid_until' => $resolutionAt->addDays(7), 'state' => 'pending', 'revision' => 1,
            'actor_reference' => $actor->value, 'reason' => 'materialize day three reminder',
            'created_at' => $resolutionAt->addDays(3), 'updated_at' => $resolutionAt->addDays(3),
        ]);

        $candidates = (new SupportResolutionReminderCandidateReader())->due($ticket,
            $resolutionAt->addDays(6));

        self::assertSame([3, 6], array_column($candidates, 'day'));
        self::assertTrue($candidates[0]['materialized']);
        self::assertFalse($candidates[1]['materialized']);
        self::assertSame(2, $candidates[0]['resolution_revision']);
        self::assertSame('support_resolution_reminder_'.$ticket->value.'_2_6', $candidates[1]['idempotency_key']);
    }

    public function test_reopened_resolution_cycle_has_no_due_reminder_candidates(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $timestamp = CarbonImmutable::parse('2027-01-01T10:00:00Z');
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => 'SUP-REMINDER-002', 'ticket_type' => 'question',
            'subject' => 'Reopened reminder candidate', 'description' => 'Reopened reminder description',
            'requester_reference' => 'requester-reference', 'account_context_reference' => 'account-context',
            'scope_reference' => 'support-scope', 'affected_entity_reference' => 'affected-entity',
            'original_provider_reference' => 'provider-reference', 'current_provider_reference' => 'provider-reference',
            'state' => 'in_progress', 'revision' => 3, 'idempotency_key' => 'support-reminder-ticket-reopened',
            'actor_reference' => $actor->value, 'reason' => 'reopen support ticket',
            'created_at' => $timestamp, 'updated_at' => $timestamp->addDays(4),
        ]);
        foreach ([
            [1, null, 'submitted', $timestamp],
            [2, 'in_progress', 'resolved', $timestamp->addDay()],
            [3, 'resolved', 'in_progress', $timestamp->addDays(2)],
        ] as [$revision, $from, $to, $recordedAt]) {
            DB::table('support_ticket_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value,
                'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
                'actor_reference' => $actor->value, 'reason' => 'support ticket lifecycle update',
                'snapshot' => '{}', 'recorded_at' => $recordedAt,
            ]);
        }

        self::assertSame([], (new SupportResolutionReminderCandidateReader())->due($ticket,
            $timestamp->addDays(8)));
    }

    public function test_resolved_cycle_has_no_due_reminders_after_its_validity_boundary(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $resolvedAt = CarbonImmutable::parse('2027-01-01T10:00:00Z');
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => 'SUP-REMINDER-003', 'ticket_type' => 'service_request',
            'subject' => 'Expired reminder candidate', 'description' => 'Expired reminder description',
            'requester_reference' => 'requester-reference', 'account_context_reference' => 'account-context',
            'scope_reference' => 'support-scope', 'affected_entity_reference' => 'affected-entity',
            'original_provider_reference' => 'provider-reference', 'current_provider_reference' => 'provider-reference',
            'state' => 'resolved', 'revision' => 2, 'idempotency_key' => 'support-reminder-expired',
            'actor_reference' => $actor->value, 'reason' => 'record resolved support ticket',
            'created_at' => $resolvedAt->subDay(), 'updated_at' => $resolvedAt,
        ]);
        foreach ([
            [1, null, 'submitted', $resolvedAt->subDay()],
            [2, 'in_progress', 'resolved', $resolvedAt],
        ] as [$revision, $from, $to, $recordedAt]) {
            DB::table('support_ticket_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value,
                'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
                'actor_reference' => $actor->value, 'reason' => 'support ticket lifecycle update',
                'snapshot' => '{}', 'recorded_at' => $recordedAt,
            ]);
        }

        self::assertSame([], (new SupportResolutionReminderCandidateReader())->due($ticket,
            $resolvedAt->addDays(7)));
    }
}
