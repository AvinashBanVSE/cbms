<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SecurityEventContracts;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolves only the exact persisted intent and verified Email destination; it never dispatches. */
final class RecoveryNoticeIntentResolver
{
    private readonly ExecutionTransaction $execution;

    private readonly RecoveryNoticeRouteAdmissionResolver $routes;

    public function __construct(?ProviderAdapterRegistry $adapters = null)
    {
        $adapters ??= new ProviderAdapterRegistry;
        $events = new EventRegistry;
        SecurityEventContracts::register($events);
        $this->execution = new ExecutionTransaction($events);
        $this->routes = new RecoveryNoticeRouteAdmissionResolver($adapters);
    }

    public function resolve(CanonicalIdentifier $intentId, CanonicalIdentifier $expectedAccount): RecoveryNoticeIntent
    {
        $rows = DB::table('required_recovery_communication_intents as i')
            ->join('recovery_notice_deliveries as d', 'd.intent_id', '=', 'i.id')
            ->join('communication_messages as msg', function (JoinClause $join): void {
                $join->on('msg.id', '=', 'd.message_id')
                    ->where('msg.template_identity', RecoveryNoticePurposeContract::IDENTITY)
                    ->where('msg.template_version', RecoveryNoticePurposeContract::VERSION)
                    ->where('msg.channel', RecoveryNoticePurposeContract::CHANNEL)
                    ->where('msg.purpose', RecoveryNoticePurposeContract::PURPOSE)
                    ->where('msg.language', RecoveryNoticePurposeContract::LANGUAGE)
                    ->where('msg.content_format', 'plain_text')
                    ->where('msg.content_hash', hash('sha256', RecoveryNoticePurposeContract::CONTENT));
            })
            ->join('durable_outbox as o', 'o.id', '=', 'i.outbox_event_id')
            ->join('execution_attempts as a', 'a.id', '=', 'o.attempt_id')
            ->join('mandatory_audit as u', 'u.attempt_id', '=', 'a.id')
            ->join('user_masters as m', 'm.id', '=', 'i.account_id')
            ->where('i.id', $intentId->value)
            ->where('i.account_id', $expectedAccount->value)
            ->where('i.message_purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('d.account_id', $expectedAccount->value)
            ->where('d.purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('d.channel', RecoveryNoticePurposeContract::CHANNEL)
            ->where('d.state', RecoveryNoticeDeliveryState::Pending->value)
            ->where('o.owner', 'security')->where('o.event', RecoveryNoticePurposeContract::SOURCE_EVENT)
            ->where('a.owner', 'security')->where('a.operation', RecoveryNoticePurposeContract::SOURCE_EVENT)
            ->where('a.status', 'committed')->where('a.context_key', $expectedAccount->value)
            ->where('u.owner', 'security')->where('u.event', RecoveryNoticePurposeContract::SOURCE_EVENT)
            ->where('u.context_key', $expectedAccount->value)
            ->get(['i.id', 'i.account_id', 'd.id as delivery_id', 'i.recovery_flow_id', 'i.recovery_purpose', 'i.message_purpose',
                'i.outbox_event_id', 'o.payload', 'o.attempt_id', 'a.request_key', 'a.outcome_key', 'u.facts',
                'm.email', 'm.email_verified']);
        $row = $rows->count() === 1 ? $rows->first() : null;

        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->account_id ?? null)
            || ! is_string($row->recovery_flow_id ?? null) || ! is_string($row->recovery_purpose ?? null)
            || ! is_string($row->message_purpose ?? null) || ! is_string($row->payload ?? null)
            || ! is_string($row->delivery_id ?? null)
            || ! is_string($row->facts ?? null) || ! is_string($row->request_key ?? null)
            || ! is_string($row->outcome_key ?? null) || ! is_string($row->attempt_id ?? null)) {
            throw new InvalidArgumentException('Recovery notice intent or verified destination is unavailable.');
        }
        $payload = json_decode($row->payload, true);
        $facts = json_decode($row->facts, true);
        if (! is_array($payload) || ! is_array($facts)
            || ($payload['account'] ?? null) !== $row->account_id
            || ($payload['flow'] ?? null) !== $row->recovery_flow_id
            || ($payload['purpose'] ?? null) !== $row->recovery_purpose
            || ($facts['account'] ?? null) !== $row->account_id
            || ($facts['flow'] ?? null) !== $row->recovery_flow_id
            || ($facts['purpose'] ?? null) !== $row->recovery_purpose
            || $row->request_key !== $row->recovery_flow_id || $row->outcome_key !== $row->recovery_flow_id
            || $row->message_purpose !== RecoveryNoticePurposeContract::PURPOSE) {
            throw new InvalidArgumentException('Recovery notice event binding is unavailable.');
        }

        $destinationUnavailable = ! RecoveryNoticeEmailEligibility::accepts($row->email_verified ?? null, $row->email ?? null);
        if ($destinationUnavailable) {
            $this->recordNotDispatched($intentId, $expectedAccount, 'eligible_email_unavailable');
            throw new InvalidArgumentException('Recovery notice intent or verified destination is unavailable.');
        }
        if ($this->nonDispatchOutcomeRecorded($intentId, $expectedAccount)) {
            throw new InvalidArgumentException('Recovery notice intent or verified destination is unavailable.');
        }

        $contracts = new MessageTemplateContractRegistry;
        RecoveryNoticePurposeContract::register($contracts);
        $message = (new MessageTemplateRenderer($contracts))->render(
            RecoveryNoticePurposeContract::IDENTITY,
            RecoveryNoticePurposeContract::VERSION,
            RecoveryNoticePurposeContract::CONTENT,
            [],
            [],
            MessageTemplateRenderMode::Live,
        );

        $binding = SecurityAccounts::binding($row->account_id);
        $principal = RecoveryNoticeSystemPrincipal::fromValidatedIntent(
            RecoveryNoticePurposeContract::SOURCE_EVENT,
            $binding['kind'],
            CanonicalIdentifier::fromString($binding['business']),
            RecoveryNoticePurposeContract::VERSION,
            $row->message_purpose,
            CanonicalIdentifier::fromString($row->id),
            CanonicalIdentifier::fromString($row->account_id),
        );

        return new RecoveryNoticeIntent($row->id, $row->account_id, $row->delivery_id, $row->id, $message, $principal);
    }

    /**
     * Resolve a route only after revalidating its persisted current configuration evidence.
     * This returns candidate references; it does not grant disclosure or dispatch capability.
     *
     * @return array{intent:RecoveryNoticeIntent,route:ProviderRouteSelectionCandidate}
     */
    public function resolveWithEligibleRoute(
        CanonicalIdentifier $intentId,
        CanonicalIdentifier $expectedAccount,
    ): array {
        $intent = $this->resolve($intentId, $expectedAccount);

        try {
            $route = (new ProviderRouteSelector)->select(
                $this->routes->resolve($intent->principal),
                ProviderChannel::Email,
                RecoveryNoticePurposeContract::PURPOSE,
                $intent->principal->contextKind,
                $intent->principal->contextId,
            );
        } catch (InvalidArgumentException $exception) {
            $this->recordNotDispatched($intentId, $expectedAccount, 'qualified_route_unavailable');
            throw new InvalidArgumentException('Recovery notice intent or qualified route is unavailable.', previous: $exception);
        }

        return ['intent' => $intent, 'route' => $route];
    }

    private function nonDispatchOutcomeRecorded(CanonicalIdentifier $intent, CanonicalIdentifier $account): bool
    {
        return DB::table('execution_attempts')
            ->where('owner', 'security')
            ->where('operation', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)
            ->where('context_key', $account->value)
            ->where('request_key', $intent->value)
            ->exists();
    }

    private function recordNotDispatched(CanonicalIdentifier $intent, CanonicalIdentifier $account, string $reason): void
    {
        if (! in_array($reason, ['eligible_email_unavailable', 'qualified_route_unavailable'], true)) {
            throw new InvalidArgumentException('Recovery notice non-dispatch reason is not registered.');
        }
        $event = RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT;
        $facts = ['account' => $account->value, 'intent' => $intent->value];
        $fingerprint = hash('sha256', json_encode([
            'event' => $event,
            'account' => $account->value,
            'intent' => $intent->value,
            'result' => 'not_dispatched',
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR));

        $this->execution->execute(
            'security',
            $event,
            $account->value,
            $intent->value,
            $fingerprint,
            RecoveryNoticeSystemPrincipal::IDENTITY,
            function (string $attemptId) use ($event, $facts, $intent, $reason): ExecutionOutcome {
                $this->execution->recordEvent($attemptId, $event, 'security', $facts);
                DB::table('recovery_notice_delivery_outcomes')->insert([
                    'id' => CanonicalIdentifier::generate()->value,
                    'intent_id' => $intent->value,
                    'account_id' => $facts['account'],
                    'attempt_id' => $attemptId,
                    'purpose' => RecoveryNoticePurposeContract::PURPOSE,
                    'channel' => RecoveryNoticePurposeContract::CHANNEL,
                    'result' => 'not_dispatched',
                    'reason' => $reason,
                    'recorded_at' => now(),
                ]);
                (new RecoveryNoticeDeliveryLedger)->suppressForNotDispatched(
                    $intent,
                    CanonicalIdentifier::fromString($facts['account']),
                    $reason,
                );

                return new ExecutionOutcome($intent->value, [
                    ...$facts,
                    'purpose' => RecoveryNoticePurposeContract::PURPOSE,
                    'result' => 'not_dispatched',
                    'reason' => $reason,
                ]);
            },
        );
    }
}
