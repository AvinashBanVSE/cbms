<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Support\SupportConversationAuthorRole;
use App\Application\Support\SupportSlaThresholdPolicy;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Projects eligible committed Support lifecycle history into the common occurrence ledger. */
final readonly class SupportNotificationEventOccurrenceProjector
{
    public function __construct(private NotificationEventOccurrenceStore $occurrences) {}

    public function project(CanonicalIdentifier $history, CanonicalIdentifier $actor, string $reason): ?CanonicalIdentifier
    {
        return DB::transaction(function () use ($history, $actor, $reason): ?CanonicalIdentifier {
            $historyRow = DB::table('support_ticket_history')->where('id', $history->value)
                ->lockForUpdate()->first();
            if ($historyRow === null || ! is_string($historyRow->ticket_id ?? null)
                || ! is_numeric($historyRow->revision ?? null) || ! is_string($historyRow->to_state ?? null)
                || ! is_string($historyRow->recorded_at ?? null) || ! is_string($historyRow->snapshot ?? null)) {
                throw new InvalidArgumentException('Support notification history is unavailable.');
            }
            $historyTicketId = $historyRow->ticket_id;
            $historyRevision = (int) $historyRow->revision;
            $historyToState = $historyRow->to_state;
            $historyRecordedAt = $historyRow->recorded_at;
            $historySnapshot = $historyRow->snapshot;
            $historyFromState = is_string($historyRow->from_state ?? null) ? $historyRow->from_state : '';
            $ticket = DB::table('support_tickets')->where('id', $historyTicketId)
                ->lockForUpdate()->first();
            if ($ticket === null || ! is_string($ticket->id ?? null)) {
                throw new InvalidArgumentException('Support notification ticket is unavailable.');
            }
            $snapshot = $this->snapshot($historySnapshot);
            $snapshotId = $snapshot['id'] ?? null;
            $snapshotRevision = $snapshot['revision'] ?? null;
            $snapshotState = $snapshot['state'] ?? null;
            if (! is_string($snapshotId) || ! is_int($snapshotRevision) || ! is_string($snapshotState)
                || $snapshotId !== $historyTicketId
                || $snapshotId !== $ticket->id
                || $snapshotRevision !== $historyRevision
                || $snapshotState !== $historyToState) {
                throw new InvalidArgumentException('Support notification history snapshot is unavailable.');
            }
            $event = $this->eventCode($historyFromState, $historyToState);
            if ($event === null) {
                return null;
            }
            $payload = $this->payload($event, $snapshot, $historyRevision);
            $occurredAt = CarbonImmutable::parse($historyRecordedAt)->utc();
            $definition = DB::table('communication_event_definitions')->where('code', $event)
                ->lockForUpdate()->first(['id']);
            if ($definition === null || ! is_string($definition->id ?? null)) {
                throw new InvalidArgumentException('Support notification event definition is unavailable.');
            }
            $definitionHistory = DB::table('communication_event_definition_history')
                ->where('event_definition_id', $definition->id)
                ->where('recorded_at', '<=', $occurredAt->format('Y-m-d H:i:s.uP'))
                ->orderByDesc('recorded_at')->orderByDesc('revision')->first(['revision', 'to_state']);
            if ($definitionHistory === null || ! is_numeric($definitionHistory->revision ?? null)
                || $definitionHistory->to_state !== NotificationEventDefinitionState::Active->value) {
                throw new InvalidArgumentException('Support notification event definition is unavailable.');
            }

            return $this->occurrences->recordCommitted(
                $history, CanonicalIdentifier::fromString($definition->id), (int) $definitionHistory->revision,
                'support.communication', ['type' => 'support.ticket', 'reference' => $ticket->id], $payload,
                $occurredAt, 'success', $ticket->id,
                $history->value, null, $event, $actor, $reason,
            );
        }, 3);
    }

    /**
     * Project only the newly assigned responsibility. Ending a prior interval
     * is part of the same replacement operation and must not create a second
     * notification occurrence.
     */
    public function projectResponsibility(
        CanonicalIdentifier $history,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($history, $actor, $reason): ?CanonicalIdentifier {
            $historyRow = DB::table('support_ticket_responsibility_history')->where('id', $history->value)
                ->lockForUpdate()->first();
            if ($historyRow === null || ! is_string($historyRow->responsibility_id ?? null)
                || ! is_numeric($historyRow->revision ?? null) || ! is_string($historyRow->action ?? null)
                || ! is_string($historyRow->snapshot ?? null) || ! is_string($historyRow->recorded_at ?? null)) {
                throw new InvalidArgumentException('Support responsibility notification history is unavailable.');
            }
            if ($historyRow->action !== 'assigned') {
                return null;
            }
            $snapshot = $this->snapshot($historyRow->snapshot);
            $responsibilityId = $snapshot['id'] ?? null;
            $ticketId = $snapshot['ticket_id'] ?? null;
            if (! is_string($responsibilityId) || $responsibilityId !== $historyRow->responsibility_id
                || ! is_string($ticketId) || $ticketId === '') {
                throw new InvalidArgumentException('Support responsibility notification snapshot is unavailable.');
            }
            $ticket = DB::table('support_tickets')->where('id', $ticketId)->lockForUpdate()
                ->first(['id', 'ticket_reference', 'scope_reference']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! is_string($ticket->ticket_reference ?? null) || ! is_string($ticket->scope_reference ?? null)
                || $ticket->id !== $ticketId) {
                throw new InvalidArgumentException('Support responsibility notification ticket is unavailable.');
            }
            $assignmentReference = $snapshot['assignment_reference'] ?? null;
            if (! is_string($assignmentReference) || $assignmentReference === ''
                || trim($assignmentReference) !== $assignmentReference) {
                throw new InvalidArgumentException('Support responsibility notification assignment is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($historyRow->recorded_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.ticket.assignment.changed', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $history,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $ticketId],
                [
                    'ticket_reference' => $ticket->ticket_reference,
                    'assignment_reference' => $assignmentReference,
                    'support_scope_reference' => $ticket->scope_reference,
                ],
                $occurredAt,
                'success',
                $ticketId,
                $history->value,
                null,
                'support.ticket.assignment.changed',
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project the explicitly modelled customer-facing conversation reply only. */
    public function projectConversationMessage(
        CanonicalIdentifier $message,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($message, $actor, $reason): ?CanonicalIdentifier {
            $row = DB::table('support_ticket_messages')->where('id', $message->value)->lockForUpdate()->first();
            if ($row === null || ! is_string($row->ticket_id ?? null)
                || ! is_numeric($row->ticket_revision ?? null) || ! is_string($row->message_reference ?? null)
                || ! is_string($row->projection ?? null) || ! is_string($row->recorded_at ?? null)) {
                throw new InvalidArgumentException('Support conversation notification message is unavailable.');
            }
            if ($row->projection !== 'customer_reply') {
                return null;
            }
            $ticket = DB::table('support_tickets')->where('id', $row->ticket_id)->lockForUpdate()
                ->first(['id', 'ticket_reference', 'scope_reference']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! is_string($ticket->ticket_reference ?? null) || ! is_string($ticket->scope_reference ?? null)
                || $ticket->id !== $row->ticket_id) {
                throw new InvalidArgumentException('Support conversation notification ticket is unavailable.');
            }
            $event = 'support.ticket.customer_reply';
            if ($row->author_participant_role !== null) {
                if (! is_string($row->author_participant_id ?? null)
                    || ! is_string($row->author_participant_role)) {
                    throw new InvalidArgumentException('Support conversation notification author is unavailable.');
                }
                $participant = DB::table('support_ticket_participants')->where('id', $row->author_participant_id)
                    ->lockForUpdate()->first(['id', 'ticket_id', 'participant_role', 'purpose', 'revoked_at']);
                if ($participant === null || $participant->id !== $row->author_participant_id
                    || $participant->ticket_id !== $row->ticket_id
                    || $participant->participant_role !== $row->author_participant_role) {
                    throw new InvalidArgumentException('Support conversation notification author binding is unavailable.');
                }
                // A revoked or repurposed participant cannot authorize a queued notification.
                if ($participant->purpose !== 'support.conversation' || $participant->revoked_at !== null) {
                    return null;
                }
                $event = SupportConversationAuthorRole::fromParticipantRole($row->author_participant_role)
                    ->notificationEvent();
            }
            $occurredAt = CarbonImmutable::parse($row->recorded_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                $event, $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $message,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $row->ticket_id],
                [
                    'ticket_reference' => $ticket->ticket_reference,
                    'message_reference' => $row->message_reference,
                    'conversation_revision' => (int) $row->ticket_revision,
                    'support_scope_reference' => $ticket->scope_reference,
                ],
                $occurredAt,
                'success',
                $row->ticket_id,
                $message->value,
                null,
                $event,
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project an immutable sanitized major-incident update without dispatching it. */
    public function projectMajorIncident(
        CanonicalIdentifier $history,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($history, $actor, $reason): ?CanonicalIdentifier {
            $historyRow = DB::table('support_major_incident_history')->where('id', $history->value)
                ->lockForUpdate()->first();
            if ($historyRow === null || ! is_string($historyRow->incident_id ?? null)
                || ! is_numeric($historyRow->revision ?? null) || ! is_string($historyRow->to_state ?? null)
                || ! is_string($historyRow->snapshot ?? null) || ! is_string($historyRow->recorded_at ?? null)) {
                throw new InvalidArgumentException('Major incident notification history is unavailable.');
            }
            $incidentId = $historyRow->incident_id;
            $historyRevision = (int) $historyRow->revision;
            $historyState = $historyRow->to_state;
            $incident = DB::table('support_major_incidents')->where('id', $incidentId)
                ->lockForUpdate()->first(['id']);
            if ($incident === null || ! is_string($incident->id ?? null) || $incident->id !== $incidentId) {
                throw new InvalidArgumentException('Major incident notification record is unavailable.');
            }
            $snapshot = $this->snapshot($historyRow->snapshot);
            if (($snapshot['id'] ?? null) !== $incidentId
                || ($snapshot['revision'] ?? null) !== $historyRevision
                || ($snapshot['state'] ?? null) !== $historyState) {
                throw new InvalidArgumentException('Major incident notification snapshot is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($historyRow->recorded_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.major_incident.updated', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $history,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.major_incident', 'reference' => $incidentId],
                [
                    'incident_reference' => $this->stringValue($snapshot, 'incident_reference'),
                    'severity' => $this->stringValue($snapshot, 'severity'),
                    'state' => $this->stringValue($snapshot, 'state'),
                    'affected_scope_reference' => $this->stringValue($snapshot, 'affected_scope_reference'),
                    'sanitized_update' => $this->stringValue($snapshot, 'current_sanitized_update'),
                ],
                $occurredAt,
                'success',
                $incidentId,
                $history->value,
                null,
                'support.major_incident.updated',
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project an authorized escalation state change against its source ticket. */
    public function projectEscalation(
        CanonicalIdentifier $history,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($history, $actor, $reason): ?CanonicalIdentifier {
            $historyRow = DB::table('support_escalation_history')->where('id', $history->value)
                ->lockForUpdate()->first();
            if ($historyRow === null || ! is_string($historyRow->escalation_id ?? null)
                || ! is_numeric($historyRow->revision ?? null) || ! is_string($historyRow->to_state ?? null)
                || ! is_string($historyRow->snapshot ?? null) || ! is_string($historyRow->recorded_at ?? null)) {
                throw new InvalidArgumentException('Support escalation notification history is unavailable.');
            }
            $escalationId = $historyRow->escalation_id;
            $historyRevision = (int) $historyRow->revision;
            $historyState = $historyRow->to_state;
            $escalation = DB::table('support_escalations')->where('id', $escalationId)
                ->lockForUpdate()->first(['id', 'source_ticket_id']);
            if ($escalation === null || ! is_string($escalation->id ?? null)
                || ! is_string($escalation->source_ticket_id ?? null) || $escalation->id !== $escalationId) {
                throw new InvalidArgumentException('Support escalation notification record is unavailable.');
            }
            $snapshot = $this->snapshot($historyRow->snapshot);
            if (($snapshot['record_id'] ?? null) !== $escalationId
                || ($snapshot['revision'] ?? null) !== $historyRevision
                || ($snapshot['state'] ?? null) !== $historyState
                || ($snapshot['source_ticket_id'] ?? null) !== $escalation->source_ticket_id) {
                throw new InvalidArgumentException('Support escalation notification snapshot is unavailable.');
            }
            $ticket = DB::table('support_tickets')->where('id', $escalation->source_ticket_id)
                ->lockForUpdate()->first(['id', 'ticket_reference', 'scope_reference']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! is_string($ticket->ticket_reference ?? null) || ! is_string($ticket->scope_reference ?? null)
                || $ticket->id !== $escalation->source_ticket_id) {
                throw new InvalidArgumentException('Support escalation notification ticket is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($historyRow->recorded_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.ticket.escalation', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $history,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $ticket->id],
                [
                    'ticket_reference' => $ticket->ticket_reference,
                    'escalation_reference' => $this->stringValue($snapshot, 'escalation_reference'),
                    'state' => $this->stringValue($snapshot, 'state'),
                    'support_scope_reference' => $ticket->scope_reference,
                ],
                $occurredAt,
                'success',
                $ticket->id,
                $history->value,
                null,
                'support.ticket.escalation',
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project an immutable recorded SLA breach; warning thresholds require a separate approved source record. */
    public function projectSlaBreach(
        CanonicalIdentifier $measurement,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($measurement, $actor, $reason): ?CanonicalIdentifier {
            $row = DB::table('support_ticket_sla_measurements')->where('id', $measurement->value)
                ->lockForUpdate()->first();
            if ($row === null || ! is_string($row->ticket_id ?? null)
                || ! is_numeric($row->ticket_revision ?? null) || ! is_string($row->cycle_type ?? null)
                || ! is_string($row->outcome ?? null) || ! is_string($row->event_at ?? null)) {
                throw new InvalidArgumentException('Support SLA notification measurement is unavailable.');
            }
            if ($row->outcome !== 'breached') {
                return null;
            }
            $ticketId = $row->ticket_id;
            $ticketRevision = (int) $row->ticket_revision;
            $ticket = DB::table('support_tickets')->where('id', $ticketId)->lockForUpdate()
                ->first(['id', 'ticket_reference', 'scope_reference']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! is_string($ticket->ticket_reference ?? null) || ! is_string($ticket->scope_reference ?? null)
                || $ticket->id !== $ticketId
                || ! DB::table('support_ticket_history')->where('ticket_id', $ticketId)
                    ->where('revision', $ticketRevision)->exists()) {
                throw new InvalidArgumentException('Support SLA notification ticket revision is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($row->event_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.ticket.sla_breach', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $measurement,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $ticketId],
                [
                    'ticket_reference' => $ticket->ticket_reference,
                    'sla_metric' => $row->cycle_type,
                    'breached_at' => $occurredAt->toIso8601String(),
                    'support_scope_reference' => $ticket->scope_reference,
                ],
                $occurredAt,
                'success',
                $ticketId,
                $measurement->value,
                null,
                'support.ticket.sla_breach',
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project one durable SLA warning without treating a threshold warning as a breach. */
    public function projectSlaWarning(
        CanonicalIdentifier $warning,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($warning, $actor, $reason): ?CanonicalIdentifier {
            $row = DB::table('support_ticket_sla_warnings')->where('id', $warning->value)
                ->lockForUpdate()->first();
            if ($row === null || ! is_string($row->ticket_id ?? null)
                || ! is_string($row->policy_reference ?? null) || ! is_string($row->policy_version ?? null)
                || ! is_string($row->cycle_type ?? null) || ! is_string($row->calendar_timezone ?? null)
                || ! is_string($row->threshold ?? null) || ! is_numeric($row->threshold ?? null)
                || ! is_string($row->reached_at ?? null)) {
                throw new InvalidArgumentException('Support SLA warning is unavailable.');
            }
            $ticket = DB::table('support_tickets')->where('id', $row->ticket_id)->lockForUpdate()
                ->first(['id', 'ticket_reference', 'scope_reference']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! is_string($ticket->ticket_reference ?? null) || ! is_string($ticket->scope_reference ?? null)
                || $ticket->id !== $row->ticket_id || $row->calendar_timezone !== 'Asia/Kolkata') {
                throw new InvalidArgumentException('Support SLA warning ticket is unavailable.');
            }
            $threshold = SupportSlaThresholdPolicy::normalizeThreshold($row->threshold);
            $occurredAt = CarbonImmutable::parse($row->reached_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.ticket.sla_warning', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $warning,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $ticket->id],
                [
                    'ticket_reference' => $ticket->ticket_reference,
                    'sla_metric' => $row->cycle_type,
                    'threshold' => $threshold,
                    'support_scope_reference' => $ticket->scope_reference,
                ],
                $occurredAt,
                'success',
                $ticket->id,
                $warning->value,
                null,
                'support.ticket.sla_warning',
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project only the accepted/rejected decision edge of an Internal Assistance Request. */
    public function projectRequestDecision(
        CanonicalIdentifier $history,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($history, $actor, $reason): ?CanonicalIdentifier {
            $historyRow = DB::table('support_internal_assistance_request_history')->where('id', $history->value)
                ->lockForUpdate()->first();
            if ($historyRow === null || ! is_string($historyRow->request_id ?? null)
                || ! is_numeric($historyRow->revision ?? null) || ! is_string($historyRow->from_state ?? null)
                || ! is_string($historyRow->to_state ?? null) || ! is_string($historyRow->snapshot ?? null)
                || ! is_string($historyRow->recorded_at ?? null)) {
                throw new InvalidArgumentException('Support request decision history is unavailable.');
            }
            if ($historyRow->from_state !== 'submitted'
                || ! in_array($historyRow->to_state, ['accepted', 'rejected'], true)) {
                return null;
            }
            $requestId = $historyRow->request_id;
            $historyRevision = (int) $historyRow->revision;
            $request = DB::table('support_internal_assistance_requests')->where('id', $requestId)
                ->lockForUpdate()->first(['id', 'source_ticket_id']);
            if ($request === null || ! is_string($request->id ?? null)
                || ! is_string($request->source_ticket_id ?? null) || $request->id !== $requestId) {
                throw new InvalidArgumentException('Support request decision record is unavailable.');
            }
            $snapshot = $this->snapshot($historyRow->snapshot);
            if (($snapshot['record_id'] ?? null) !== $requestId
                || ($snapshot['revision'] ?? null) !== $historyRevision
                || ($snapshot['state'] ?? null) !== $historyRow->to_state
                || ($snapshot['source_ticket_id'] ?? null) !== $request->source_ticket_id) {
                throw new InvalidArgumentException('Support request decision snapshot is unavailable.');
            }
            $ticket = DB::table('support_tickets')->where('id', $request->source_ticket_id)
                ->lockForUpdate()->first(['id', 'ticket_reference', 'scope_reference']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! is_string($ticket->ticket_reference ?? null) || ! is_string($ticket->scope_reference ?? null)
                || $ticket->id !== $request->source_ticket_id) {
                throw new InvalidArgumentException('Support request decision ticket is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($historyRow->recorded_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.ticket.request_decision', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $history,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $ticket->id],
                [
                    'ticket_reference' => $ticket->ticket_reference,
                    'request_reference' => $this->stringValue($snapshot, 'request_reference'),
                    'decision' => $historyRow->to_state,
                    'support_scope_reference' => $ticket->scope_reference,
                ],
                $occurredAt,
                'success',
                $ticket->id,
                $history->value,
                null,
                'support.ticket.request_decision',
                $actor,
                $reason,
            );
        }, 3);
    }

    /** Project a materialized feedback request only for its exact closed-ticket revision. */
    public function projectFeedbackRequest(
        CanonicalIdentifier $scheduledOccurrence,
        CanonicalIdentifier $ticket,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?CanonicalIdentifier {
        return DB::transaction(function () use ($scheduledOccurrence, $ticket, $actor, $reason): ?CanonicalIdentifier {
            $schedule = DB::table('communication_notification_schedule_occurrences')
                ->where('id', $scheduledOccurrence->value)->lockForUpdate()->first([
                    'id', 'idempotency_key',
                ]);
            if ($schedule === null || ! is_string($schedule->id ?? null)
                || ! is_string($schedule->idempotency_key ?? null) || $schedule->id !== $scheduledOccurrence->value) {
                throw new InvalidArgumentException('Support feedback request schedule is unavailable.');
            }
            $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()
                ->first(['id', 'ticket_reference', 'scope_reference', 'state', 'revision']);
            if ($ticketRow === null || ! is_string($ticketRow->id ?? null)
                || ! is_string($ticketRow->ticket_reference ?? null) || ! is_string($ticketRow->scope_reference ?? null)
                || ! is_numeric($ticketRow->revision ?? null)
                || $ticketRow->state !== 'closed' || $ticketRow->id !== $ticket->value) {
                throw new InvalidArgumentException('Support feedback request ticket is unavailable.');
            }
            $closedRevision = (int) $ticketRow->revision;
            $expectedKey = 'support_feedback_request_'.$ticket->value.'_'.$closedRevision;
            if ($schedule->idempotency_key !== $expectedKey) {
                throw new InvalidArgumentException('Support feedback request schedule binding is unavailable.');
            }
            $closure = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->where('revision', $closedRevision)->where('to_state', 'closed')
                ->first(['recorded_at']);
            if ($closure === null || ! is_string($closure->recorded_at ?? null)) {
                throw new InvalidArgumentException('Support feedback request closure is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($closure->recorded_at)->utc();
            [$definitionId, $definitionRevision] = $this->activeDefinition(
                'support.feedback.requested', $occurredAt,
            );

            return $this->occurrences->recordCommitted(
                $scheduledOccurrence,
                $definitionId,
                $definitionRevision,
                'support.communication',
                ['type' => 'support.ticket', 'reference' => $ticket->value],
                [
                    'ticket_reference' => $ticketRow->ticket_reference,
                    'close_revision' => $closedRevision,
                ],
                $occurredAt,
                'success',
                $ticket->value,
                $scheduledOccurrence->value,
                null,
                'support.feedback.requested',
                $actor,
                $reason,
            );
        }, 3);
    }

    private function eventCode(string $from, string $to): ?string
    {
        return match ($to) {
            'submitted' => 'support.ticket.submitted',
            'awaiting_customer' => 'support.ticket.awaiting_customer',
            'resolved' => 'support.ticket.resolved',
            'closed' => 'support.ticket.closed',
            'cancelled' => 'support.ticket.cancelled',
            'rejected' => 'support.ticket.rejected',
            'in_progress' => $from === 'resolved' ? 'support.ticket.reopened' : null,
            default => null,
        };
    }

    /** @param array<array-key,mixed> $snapshot
     * @return array<string,string|int>
     */
    private function payload(string $event, array $snapshot, int $revision): array
    {
        $state = $snapshot['state'] ?? null;
        if (! is_string($state) || $state === '' || trim($state) !== $state) {
            throw new InvalidArgumentException('Support notification ticket state is unavailable.');
        }
        $payload = [
            'ticket_reference' => $this->stringValue($snapshot, 'ticket_reference'),
            'state' => $state,
            'support_scope_reference' => $this->stringValue($snapshot, 'scope_reference'),
        ];
        if (in_array($event, ['support.ticket.closed', 'support.ticket.cancelled'], true)) {
            $payload['close_revision'] = $revision;
        }
        if ($event === 'support.ticket.rejected') {
            $payload['rejection_revision'] = $revision;
        }

        return $payload;
    }

    /** @return array<string,mixed> */
    private function snapshot(string $json): array
    {
        try {
            $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support notification history snapshot is unavailable.', previous: $exception);
        }
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException('Support notification history snapshot is unavailable.');
        }
        $result = [];
        foreach ($value as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Support notification history snapshot is unavailable.');
            }
            $result[$key] = $nested;
        }

        return $result;
    }

    /** @return array{0:CanonicalIdentifier,1:int} */
    private function activeDefinition(string $code, CarbonImmutable $occurredAt): array
    {
        $definition = DB::table('communication_event_definitions')->where('code', $code)
            ->lockForUpdate()->first(['id']);
        if ($definition === null || ! is_string($definition->id ?? null)) {
            throw new InvalidArgumentException('Support notification event definition is unavailable.');
        }
        $history = DB::table('communication_event_definition_history')
            ->where('event_definition_id', $definition->id)
            ->where('recorded_at', '<=', $occurredAt->format('Y-m-d H:i:s.uP'))
            ->orderByDesc('recorded_at')->orderByDesc('revision')->first(['revision', 'to_state']);
        if ($history === null || ! is_numeric($history->revision ?? null)
            || $history->to_state !== NotificationEventDefinitionState::Active->value) {
            throw new InvalidArgumentException('Support notification event definition is unavailable.');
        }

        return [CanonicalIdentifier::fromString($definition->id), (int) $history->revision];
    }

    /** @param array<array-key,mixed> $snapshot */
    private function stringValue(array $snapshot, string $key): string
    {
        $value = $snapshot[$key] ?? null;
        if (! is_string($value) || $value === '' || trim($value) !== $value) {
            throw new InvalidArgumentException('Support notification history snapshot is unavailable.');
        }

        return $value;
    }
}
