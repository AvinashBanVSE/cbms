<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Security\SecurityEventContracts;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Projects committed security outbox events into the common occurrence ledger without dispatching them. */
final readonly class SecurityNotificationEventOccurrenceProjector
{
    public function __construct(private NotificationEventOccurrenceStore $occurrences) {}

    public function project(CanonicalIdentifier $outbox, CanonicalIdentifier $actor, string $reason): CanonicalIdentifier
    {
        return DB::transaction(function () use ($outbox, $actor, $reason): CanonicalIdentifier {
            $row = DB::table('durable_outbox')->where('id', $outbox->value)->lockForUpdate()->first();
            if ($row === null || $row->owner !== 'security' || ! is_string($row->event ?? null)
                || ! is_string($row->payload ?? null) || ! is_string($row->attempt_id ?? null)
                || ! is_string($row->created_at ?? null)) {
                throw new InvalidArgumentException('Security notification outbox event is unavailable.');
            }
            $context = $this->context($row->event, $row->payload);
            $attempt = DB::table('execution_attempts')->where('id', $row->attempt_id)->lockForUpdate()
                ->first(['owner', 'operation', 'context_key', 'status']);
            if ($attempt === null || $attempt->owner !== 'security' || $attempt->operation !== $row->event
                || $attempt->context_key !== $context['account'] || $attempt->status !== 'committed'
                || DB::table('mandatory_audit')->where('attempt_id', $row->attempt_id)
                    ->where('owner', 'security')->where('event', $row->event)
                    ->where('context_key', $context['account'])->count() !== 1) {
                throw new InvalidArgumentException('Security notification outbox commit is unavailable.');
            }
            $occurredAt = CarbonImmutable::parse($row->created_at)->utc();
            $definition = DB::table('communication_event_definitions')->where('code', $row->event)
                ->lockForUpdate()->first(['id']);
            if ($definition === null || ! is_string($definition->id ?? null)) {
                throw new InvalidArgumentException('Security notification event definition is unavailable.');
            }
            $history = DB::table('communication_event_definition_history')
                ->where('event_definition_id', $definition->id)
                ->where('recorded_at', '<=', $occurredAt->format('Y-m-d H:i:s.uP'))
                ->orderByDesc('recorded_at')->orderByDesc('revision')->first(['revision', 'to_state']);
            if ($history === null || ! is_numeric($history->revision ?? null)
                || $history->to_state !== NotificationEventDefinitionState::Active->value) {
                throw new InvalidArgumentException('Security notification event definition is unavailable.');
            }

            return $this->occurrences->recordCommitted(
                $outbox, CanonicalIdentifier::fromString($definition->id), (int) $history->revision,
                'account.security', $context['context'], $context['payload'],
                $occurredAt, 'success', $context['account'],
                $row->attempt_id, null, $row->event, $actor, $reason,
            );
        }, 3);
    }

    /** @return array{context:array{type:string,reference:string},payload:array<string,mixed>,account:string} */
    private function context(string $event, string $payloadJson): array
    {
        try {
            $payload = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Security notification outbox payload is unavailable.', previous: $exception);
        }
        if (! is_array($payload) || array_is_list($payload) || ! isset($payload['account'])
            || ! is_string($payload['account'])) {
            throw new InvalidArgumentException('Security notification outbox payload is unavailable.');
        }
        $normalizedPayload = [];
        foreach ($payload as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Security notification outbox payload is unavailable.');
            }
            $normalizedPayload[$key] = $value;
        }
        $account = CanonicalIdentifier::fromString($payload['account']);
        $sessionEvents = [
            SecurityEventContracts::LOGIN_SUCCEEDED, SecurityEventContracts::TOKEN_REPLAY,
            SecurityEventContracts::SESSION_REVOKED, SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL,
            SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS, SecurityEventContracts::SESSION_LOGGED_OUT,
            SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED,
        ];
        $type = in_array($event, $sessionEvents, true) ? 'security.session' : match ($event) {
            SecurityEventContracts::PASSWORD_CHANGED, SecurityEventContracts::AUTHENTICATOR_CHANGED,
            SecurityEventContracts::RECOVERY_INITIATED, SecurityEventContracts::RECOVERY_COMPLETED => 'security.account',
            default => throw new InvalidArgumentException('Security notification outbox event is unavailable.'),
        };
        $reference = $type === 'security.session' ? ($payload['session'] ?? null) : $payload['account'];
        if (! is_string($reference)) {
            throw new InvalidArgumentException('Security notification outbox payload is unavailable.');
        }
        CanonicalIdentifier::fromString($reference);

        return ['context' => ['type' => $type, 'reference' => $reference], 'payload' => $normalizedPayload,
            'account' => $account->value];
    }
}
