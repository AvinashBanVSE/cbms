<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Communication\NotificationEventDefinitionState;
use App\Application\Communication\NotificationEventOccurrenceStore;
use App\Application\Communication\NotificationTimingLedger;
use App\Application\Communication\SupportNotificationEventOccurrenceProjector;
use App\Application\Support\InternalAssistanceRequestLedger;
use App\Application\Support\InternalAssistanceRequestState;
use App\Application\Support\MajorIncidentLedger;
use App\Application\Support\MajorIncidentState;
use App\Application\Support\SupportConversationLedger;
use App\Application\Support\SupportConversationProjection;
use App\Application\Support\SupportEscalationLedger;
use App\Application\Support\SupportEscalationState;
use App\Application\Support\SupportFeedbackRequestCandidateReader;
use App\Application\Support\SupportFeedbackRequestMaterializer;
use App\Application\Support\SupportNotificationEventCatalog;
use App\Application\Support\SupportParticipantLedger;
use App\Application\Support\SupportResponsibilityLedger;
use App\Application\Support\SupportSlaCycleType;
use App\Application\Support\SupportSlaMeasurementLedger;
use App\Application\Support\SupportSlaMeasurementOutcome;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportNotificationEventOccurrenceProjectorTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_closed_support_history_is_projected_idempotently_without_dispatch(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.closed'];
        $event = $catalogue->register(
            'support.ticket.closed', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support closed event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support closed event contract reviewed'], $actor, 'activate support closed event');

        DB::transaction(function () use ($tickets, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-001', 'service_request', 'Closed support event', 'Closed event details.',
                'requester-event', 'account-event', 'scope-event', 'entity-event',
                'provider-event', 'provider-event', 'support-event-ticket', $actor,
                'materialize support event ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start support event ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve support event ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close support event ticket');
        });

        $history = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
            ->where('to_state', SupportTicketState::Closed->value)->value('id');
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($this->requiredString($history, 'closed history'),
            $this->projectedValue($projector->project(CanonicalIdentifier::fromString(
                $this->requiredString($history, 'closed history'),
            ), $actor,
                'project support closed event')));
        self::assertSame($this->requiredString($history, 'closed history'),
            $this->projectedValue($projector->project(CanonicalIdentifier::fromString(
                $this->requiredString($history, 'closed history'),
            ), $actor,
                'replay support closed event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-001', $payload['ticket_reference'] ?? null);
        self::assertSame(4, $payload['close_revision'] ?? null);
        self::assertSame(['notification_event_definitions.register', 'notification_event_definitions.activate',
            'notification_event_occurrences.record_committed'], $this->operations);
    }

    public function test_projection_fails_closed_when_lifecycle_definition_is_not_active(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.closed'];
        $catalogue->register(
            'support.ticket.closed', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register draft support closed event',
        );
        DB::transaction(function () use ($tickets, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-002', 'question', 'Draft support event', 'Draft event details.',
                'requester-event-2', 'account-event-2', 'scope-event-2', 'entity-event-2',
                'provider-event-2', 'provider-event-2', 'support-event-ticket-2', $actor,
                'materialize draft support event ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start draft support event ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve draft support event ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close draft support event ticket');
        });
        $history = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
            ->where('to_state', SupportTicketState::Closed->value)->value('id');

        $this->expectException(InvalidArgumentException::class);
        (new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this)))
            ->project(CanonicalIdentifier::fromString($this->requiredString($history, 'draft history')), $actor,
                'reject draft support event projection');
    }

    public function test_historical_support_transition_projects_after_a_later_transition(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.resolved'];
        $event = $catalogue->register(
            'support.ticket.resolved', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register historical support resolved event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'historical support resolved event reviewed'], $actor, 'activate historical support resolved event');

        DB::transaction(function () use ($tickets, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-003', 'service_request', 'Historical support event', 'Historical event details.',
                'requester-event-3', 'account-event-3', 'scope-event-3', 'entity-event-3',
                'provider-event-3', 'provider-event-3', 'support-event-ticket-3', $actor,
                'materialize historical support event ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start historical support event ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve historical support event ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close historical support event ticket');
        });

        $history = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
            ->where('to_state', SupportTicketState::Resolved->value)->value('id');
        $catalogue->transition($event, 2, NotificationEventDefinitionState::Inactive,
            ['review' => 'pause historical support event processing'], $actor, 'deactivate historical support event');
        $projected = (new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this)))
            ->project(CanonicalIdentifier::fromString($this->requiredString($history, 'resolved history')), $actor,
                'project historical resolved support event');

        self::assertSame($this->requiredString($history, 'resolved history'), $this->projectedValue($projected));
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('resolved', $payload['state'] ?? null);
    }

    public function test_new_support_assignment_projects_once_without_projecting_the_ended_interval(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $responsibilities = new SupportResponsibilityLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.assignment.changed'];
        $event = $catalogue->register(
            'support.ticket.assignment.changed', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support assignment event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support assignment event contract reviewed'], $actor,
            'activate support assignment event');

        DB::transaction(function () use ($tickets, $responsibilities, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-004', 'service_request', 'Assignment event', 'Assignment event details.',
                'requester-event-4', 'account-event-4', 'scope-event-4', 'entity-event-4',
                'provider-event-4', 'provider-event-4', 'support-event-ticket-4', $actor,
                'materialize assignment event ticket',
            );
            $responsibilities->assign(
                CanonicalIdentifier::generate(), $ticket, 1, 'ASSIGN-EVENT-004', 'desk-event-4',
                'queue-event-4', 'agent-event-4', 'support-event-assignment-4', $actor,
                'assign support event ticket',
            );
        });

        $history = DB::table('support_ticket_responsibility_history')
            ->where('action', 'assigned')->value('id');
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($this->requiredString($history, 'assignment history'),
            $this->projectedValue($projector->projectResponsibility(
                CanonicalIdentifier::fromString($this->requiredString($history, 'assignment history')), $actor,
                'project support assignment event')));
        self::assertSame($this->requiredString($history, 'assignment history'),
            $this->projectedValue($projector->projectResponsibility(
                CanonicalIdentifier::fromString($this->requiredString($history, 'assignment history')), $actor,
                'replay support assignment event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-004', $payload['ticket_reference'] ?? null);
        self::assertSame('ASSIGN-EVENT-004', $payload['assignment_reference'] ?? null);
    }

    public function test_customer_reply_projects_once_and_internal_notes_remain_non_projecting(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $messages = new SupportConversationLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.customer_reply'];
        $event = $catalogue->register(
            'support.ticket.customer_reply', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support reply event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support reply event contract reviewed'], $actor,
            'activate support reply event');

        $message = CanonicalIdentifier::generate();
        DB::transaction(function () use (
            $tickets, $participants, $messages, $ticket, $participant, $message, $actor,
        ): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-005', 'service_request', 'Reply event', 'Reply event details.',
                'requester-event-5', 'account-event-5', 'scope-event-5', 'entity-event-5',
                'provider-event-5', 'provider-event-5', 'support-event-ticket-5', $actor,
                'materialize reply event ticket',
            );
            $participants->add(
                $participant, $ticket, 'customer-event-5', 'customer', 'account-event-5',
                'support.conversation', 'normal', 'support-participant-key-5', $actor,
                'grant customer reply participant',
            );
            $messages->append(
                $message, $ticket, 1, 'MSG-EVENT-005', SupportConversationProjection::CustomerReply,
                'scope-event-5', 'requester-event-5', $participant, 'Customer reply body.',
                'support-event-message-5', $actor, 'append customer reply', $participant, 'customer',
            );
        });

        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($message->value,
            $this->projectedValue($projector->projectConversationMessage($message, $actor, 'project customer reply')));
        self::assertSame($message->value,
            $this->projectedValue($projector->projectConversationMessage($message, $actor, 'replay customer reply')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-005', $payload['ticket_reference'] ?? null);
        self::assertSame('MSG-EVENT-005', $payload['message_reference'] ?? null);
        self::assertSame(1, $payload['conversation_revision'] ?? null);
    }

    public function test_bound_provider_agent_reply_projects_the_agent_event_without_a_new_visibility_projection(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $message = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $messages = new SupportConversationLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.agent_reply'];
        $event = $catalogue->register(
            'support.ticket.agent_reply', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support agent reply event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support agent reply event contract reviewed'], $actor,
            'activate support agent reply event');

        DB::transaction(function () use (
            $tickets, $participants, $messages, $ticket, $participant, $message, $actor,
        ): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-005A', 'service_request', 'Agent reply event', 'Agent reply event details.',
                'requester-event-5a', 'account-event-5a', 'scope-event-5a', 'entity-event-5a',
                'provider-event-5a', 'provider-event-5a', 'support-event-ticket-5a', $actor,
                'materialize agent reply event ticket',
            );
            $participants->add(
                $participant, $ticket, 'agent-event-5a', 'provider_agent', 'provider-event-5a',
                'support.conversation', 'normal', 'support-participant-key-5a', $actor,
                'grant agent reply event participant',
            );
            $messages->append(
                $message, $ticket, 1, 'MSG-EVENT-005A', SupportConversationProjection::CustomerReply,
                'scope-event-5a', null, $participant, 'Agent reply body.', 'support-event-message-5a',
                $actor, 'append bound agent reply', $participant, 'provider_agent',
            );
        });

        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($message->value,
            $this->projectedValue($projector->projectConversationMessage($message, $actor, 'project agent reply')));
        self::assertSame($message->value,
            $this->projectedValue($projector->projectConversationMessage($message, $actor, 'replay agent reply')));
        self::assertSame('support.ticket.agent_reply', DB::table('communication_event_occurrences')->value('code'));
    }

    public function test_revoked_reply_participant_fences_queued_notification_projection(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $message = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $messages = new SupportConversationLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.agent_reply'];
        $event = $catalogue->register(
            'support.ticket.agent_reply', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register revoked agent reply event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'revoked agent reply event contract reviewed'], $actor,
            'activate revoked agent reply event');

        DB::transaction(function () use (
            $tickets, $participants, $messages, $ticket, $participant, $message, $actor,
        ): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-005B', 'service_request', 'Revoked reply event', 'Revoked reply event details.',
                'requester-event-5b', 'account-event-5b', 'scope-event-5b', 'entity-event-5b',
                'provider-event-5b', 'provider-event-5b', 'support-event-ticket-5b', $actor,
                'materialize revoked reply event ticket',
            );
            $participants->add(
                $participant, $ticket, 'agent-event-5b', 'provider_agent', 'provider-event-5b',
                'support.conversation', 'normal', 'support-participant-key-5b', $actor,
                'grant revocable agent reply participant',
            );
            $messages->append(
                $message, $ticket, 1, 'MSG-EVENT-005B', SupportConversationProjection::CustomerReply,
                'scope-event-5b', null, $participant, 'Revoked agent reply body.', 'support-event-message-5b',
                $actor, 'append revocable agent reply', $participant, 'provider_agent',
            );
            $participants->revoke($participant, 1, $actor, 'revoke agent reply participant');
        });

        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertNull($projector->projectConversationMessage($message, $actor, 'project revoked agent reply'));
        self::assertSame(0, DB::table('communication_event_occurrences')->count());
    }

    public function test_major_incident_history_projects_sanitized_updates_idempotently(): void
    {
        $actor = CanonicalIdentifier::generate();
        $incident = CanonicalIdentifier::generate();
        $incidents = new MajorIncidentLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.major_incident.updated'];
        $event = $catalogue->register(
            'support.major_incident.updated', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register major incident event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'major incident event contract reviewed'], $actor,
            'activate major incident event');

        DB::transaction(function () use ($incidents, $incident, $actor): void {
            $incidents->materializeReported(
                $incident, 'INC-EVENT-006', 'scope-event-6', 'P1', 'Service interruption',
                'Service interruption is being investigated.', CanonicalIdentifier::generate(),
                'incident-event-6', $actor, 'materialize major incident event',
            );
            $incidents->transition(
                $incident, 1, MajorIncidentState::Investigating,
                'Investigation is in progress.', 'evidence-event-6', $actor,
                'investigate major incident event',
            );
        });

        $history = DB::table('support_major_incident_history')
            ->where('incident_id', $incident->value)->where('revision', 2)->value('id');
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($this->requiredString($history, 'incident history'),
            $this->projectedValue($projector->projectMajorIncident(
                CanonicalIdentifier::fromString($this->requiredString($history, 'incident history')), $actor,
                'project major incident event')));
        self::assertSame($this->requiredString($history, 'incident history'),
            $this->projectedValue($projector->projectMajorIncident(
                CanonicalIdentifier::fromString($this->requiredString($history, 'incident history')), $actor,
                'replay major incident event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('INC-EVENT-006', $payload['incident_reference'] ?? null);
        self::assertSame('P1', $payload['severity'] ?? null);
        self::assertSame('investigating', $payload['state'] ?? null);
        self::assertSame('scope-event-6', $payload['affected_scope_reference'] ?? null);
        self::assertSame('Investigation is in progress.', $payload['sanitized_update'] ?? null);
    }

    public function test_escalation_history_projects_against_the_source_ticket_idempotently(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $escalation = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $escalations = new SupportEscalationLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.escalation'];
        $event = $catalogue->register(
            'support.ticket.escalation', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support escalation event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support escalation event contract reviewed'], $actor,
            'activate support escalation event');

        DB::transaction(function () use ($tickets, $escalations, $ticket, $escalation, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-007', 'service_request', 'Escalation event', 'Escalation event details.',
                'requester-event-7', 'account-event-7', 'scope-event-7', 'entity-event-7',
                'provider-event-7', 'provider-event-7', 'support-event-ticket-7', $actor,
                'materialize escalation event ticket',
            );
            $escalations->create(
                $escalation, 'ESC-EVENT-007', $ticket, 'functional', 'desk-event-7',
                'receiving-desk-event-7', '{"reason":"specialist review"}',
                'support-escalation-event-7', $actor, 'create support escalation event',
            );
            $escalations->transition(
                $escalation, 1, SupportEscalationState::Accepted, $actor,
                'accept support escalation event',
            );
        });

        $history = DB::table('support_escalation_history')
            ->where('escalation_id', $escalation->value)->where('revision', 2)->value('id');
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($this->requiredString($history, 'escalation history'),
            $this->projectedValue($projector->projectEscalation(
                CanonicalIdentifier::fromString($this->requiredString($history, 'escalation history')), $actor,
                'project support escalation event')));
        self::assertSame($this->requiredString($history, 'escalation history'),
            $this->projectedValue($projector->projectEscalation(
                CanonicalIdentifier::fromString($this->requiredString($history, 'escalation history')), $actor,
                'replay support escalation event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-007', $payload['ticket_reference'] ?? null);
        self::assertSame('ESC-EVENT-007', $payload['escalation_reference'] ?? null);
        self::assertSame('accepted', $payload['state'] ?? null);
        self::assertSame('scope-event-7', $payload['support_scope_reference'] ?? null);
    }

    public function test_recorded_sla_breach_projects_once_and_non_breaches_do_not_project(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $measurement = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $sla = new SupportSlaMeasurementLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.sla_breach'];
        $event = $catalogue->register(
            'support.ticket.sla_breach', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support SLA breach event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support SLA breach event contract reviewed'], $actor,
            'activate support SLA breach event');
        $eventAt = new \DateTimeImmutable('+5 seconds', new \DateTimeZone('UTC'));

        DB::transaction(function () use ($tickets, $sla, $ticket, $measurement, $actor, $eventAt): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-008', 'service_request', 'SLA event', 'SLA event details.',
                'requester-event-8', 'account-event-8', 'scope-event-8', 'entity-event-8',
                'provider-event-8', 'provider-event-8', 'support-event-ticket-8', $actor,
                'materialize SLA event ticket',
            );
            $sla->record(
                $measurement, $ticket, 1, 'cycle-event-8', SupportSlaCycleType::Resolution,
                SupportSlaMeasurementOutcome::Breached, 'policy-event-8', '1', 'calendar-event-8',
                '1', 'Asia/Kolkata', $eventAt,
                3600, 'sla-event-8', $actor, 'record SLA breach event',
            );
        });

        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($measurement->value,
            $this->projectedValue($projector->projectSlaBreach($measurement, $actor, 'project SLA breach event')));
        self::assertSame($measurement->value,
            $this->projectedValue($projector->projectSlaBreach($measurement, $actor, 'replay SLA breach event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-008', $payload['ticket_reference'] ?? null);
        self::assertSame('resolution', $payload['sla_metric'] ?? null);
        self::assertSame(CarbonImmutable::instance($eventAt)->utc()->toIso8601String(), $payload['breached_at'] ?? null);
        self::assertSame('scope-event-8', $payload['support_scope_reference'] ?? null);
    }

    public function test_internal_assistance_request_decision_projects_only_the_decision_edge(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $request = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $requests = new InternalAssistanceRequestLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.request_decision'];
        $event = $catalogue->register(
            'support.ticket.request_decision', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support request decision event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support request decision event contract reviewed'], $actor,
            'activate support request decision event');

        DB::transaction(function () use ($tickets, $requests, $ticket, $request, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-009', 'service_request', 'Request decision event',
                'Request decision event details.', 'requester-event-9', 'account-event-9',
                'scope-event-9', 'entity-event-9', 'provider-event-9', 'provider-event-9',
                'support-event-ticket-9', $actor, 'materialize request decision event ticket',
            );
            $requests->materializeSubmitted(
                $request, 'IAR-EVENT-009', $ticket, 'submitting-desk-event-9',
                'receiving-desk-event-9', 'diagnostic_assistance', 'iar-event-9', $actor,
                'create request decision event',
            );
            $requests->transition(
                $request, 1, InternalAssistanceRequestState::Accepted, $actor,
                'accept request decision event',
            );
        });

        $history = DB::table('support_internal_assistance_request_history')
            ->where('request_id', $request->value)->where('revision', 2)->value('id');
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($this->requiredString($history, 'request decision history'),
            $this->projectedValue($projector->projectRequestDecision(
                CanonicalIdentifier::fromString($this->requiredString($history, 'request decision history')), $actor,
                'project support request decision event')));
        self::assertSame($this->requiredString($history, 'request decision history'),
            $this->projectedValue($projector->projectRequestDecision(
                CanonicalIdentifier::fromString($this->requiredString($history, 'request decision history')), $actor,
                'replay support request decision event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-009', $payload['ticket_reference'] ?? null);
        self::assertSame('IAR-EVENT-009', $payload['request_reference'] ?? null);
        self::assertSame('accepted', $payload['decision'] ?? null);
        self::assertSame('scope-event-9', $payload['support_scope_reference'] ?? null);
    }

    public function test_materialized_feedback_request_projects_once_for_the_closed_revision(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.feedback.requested'];
        $event = $catalogue->register(
            'support.feedback.requested', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register support feedback event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'support feedback event contract reviewed'], $actor,
            'activate support feedback event');

        $materialized = null;
        DB::transaction(function () use ($tickets, $ticket, $actor, $policy, &$materialized): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-EVENT-010', 'service_request', 'Feedback event', 'Feedback event details.',
                'requester-event-10', 'account-event-10', 'scope-event-10', 'entity-event-10',
                'provider-event-10', 'provider-event-10', 'support-event-ticket-10', $actor,
                'materialize feedback event ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start feedback event ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve feedback event ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close feedback event ticket');
            $materialized = (new SupportFeedbackRequestMaterializer(
                new SupportFeedbackRequestCandidateReader, new NotificationTimingLedger,
            ))->materialize($ticket, $policy, $actor, 'materialize support feedback event');
        });

        self::assertNotNull($materialized);
        $occurrence = CanonicalIdentifier::fromString($materialized['occurrence']);
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($occurrence->value,
            $this->projectedValue($projector->projectFeedbackRequest($occurrence, $ticket, $actor,
                'project support feedback event')));
        self::assertSame($occurrence->value,
            $this->projectedValue($projector->projectFeedbackRequest($occurrence, $ticket, $actor,
                'replay support feedback event')));

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payload = $this->decodePayload(DB::table('communication_event_occurrences')->value('payload'));
        self::assertSame('SUP-EVENT-010', $payload['ticket_reference'] ?? null);
        self::assertSame(4, $payload['close_revision'] ?? null);
    }

    private function requiredString(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException("{$label} is unavailable.");
        }

        return $value;
    }

    private function projectedValue(?CanonicalIdentifier $value): string
    {
        if ($value === null) {
            throw new InvalidArgumentException('Projected occurrence is unavailable.');
        }

        return $value->value;
    }

    /** @return array<string,mixed> */
    private function decodePayload(mixed $value): array
    {
        $payload = json_decode($this->requiredString($value, 'occurrence payload'), true,
            512, JSON_THROW_ON_ERROR);
        if (! is_array($payload)) {
            throw new InvalidArgumentException('Occurrence payload is unavailable.');
        }

        $result = [];
        foreach ($payload as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Occurrence payload keys are unavailable.');
            }
            $result[$key] = $item;
        }

        return $result;
    }
}
