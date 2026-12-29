<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Captures committed event occurrences transactionally; it does not evaluate policies or dispatch messages. */
final readonly class NotificationEventOccurrenceStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    /**
     * The owning domain transaction must call this only after its business mutation is valid.
     * The occurrence insert participates in that transaction and is idempotent by occurrence identity.
     *
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $payload
     */
    public function recordCommitted(
        CanonicalIdentifier $occurrence,
        CanonicalIdentifier $event,
        int $expectedDefinitionRevision,
        string $purpose,
        array $context,
        array $payload,
        CarbonImmutable $occurredAt,
        string $outcome,
        ?string $relatedRecordReference,
        ?string $correlationReference,
        ?string $causationReference,
        ?string $operationReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use (
            $occurrence, $event, $expectedDefinitionRevision, $purpose, $context, $payload, $occurredAt,
            $outcome, $relatedRecordReference, $correlationReference, $causationReference, $operationReference,
            $actor, $reason,
        ): CanonicalIdentifier {
            $this->validateInput($expectedDefinitionRevision, $outcome, $reason);
            SecurityChangeFence::acquire();
            $definition = DB::table('communication_event_definitions')->where('id', $event->value)
                ->lockForUpdate()->first(['id', 'code', 'definition', 'state', 'revision']);
            if ($definition === null) {
                throw new InvalidArgumentException('Notification event occurrence definition is unavailable.');
            }
            $definitionId = DatabaseRow::string($definition, 'id');
            $definitionJson = DatabaseRow::string($definition, 'definition');
            $definitionCode = DatabaseRow::string($definition, 'code');
            $definitionRevision = DatabaseRow::integer($definition, 'revision');
            $definitionState = NotificationEventDefinitionState::tryFrom(DatabaseRow::string($definition, 'state'));
            if ($definitionState === null) {
                throw new InvalidArgumentException('Notification event occurrence definition is unavailable.');
            }
            $existing = DB::table('communication_event_occurrences')->where('id', $occurrence->value)
                ->lockForUpdate()->first();
            $historicalReplay = $existing !== null
                && DatabaseRow::nullableString($existing, 'definition_id') === $event->value
                && DatabaseRow::integer($existing, 'definition_revision') === $expectedDefinitionRevision;
            $historicalDefinition = $this->wasActiveAt($event->value, $expectedDefinitionRevision, $occurredAt);
            if (! $historicalReplay && ! $historicalDefinition
                && $definitionRevision !== $expectedDefinitionRevision) {
                throw new InvalidArgumentException('Notification event occurrence definition is unavailable.');
            }
            if ($existing === null && $definitionState !== NotificationEventDefinitionState::Active && ! $historicalDefinition) {
                throw new InvalidArgumentException('Notification event occurrence definition is unavailable.');
            }
            $contract = NotificationEventDefinitionContract::fromArray($this->decode($definitionJson));
            $contract->validateOccurrence($purpose, $context, $payload);
            $contextJson = $this->jsonObject($context, 'Event occurrence context is unavailable.');
            $payloadJson = $this->jsonObject($payload, 'Event occurrence payload is unavailable.');
            $references = $this->references($relatedRecordReference, $correlationReference,
                $causationReference, $operationReference);
            $after = [
                'id' => $occurrence->value, 'definition_id' => $event->value,
                'definition_revision' => $expectedDefinitionRevision, 'code' => $definitionCode,
                'source' => $contract->source, 'producer' => $contract->producer, 'purpose' => $purpose,
                'context' => $context, 'payload' => $payload, 'occurred_at' => $occurredAt->toIso8601String(),
                'outcome' => $outcome, ...$references,
            ];
            if ($existing !== null) {
                if ($this->sameOccurrence($existing, $after, $contextJson, $payloadJson)) {
                    return $occurrence;
                }
                throw new InvalidArgumentException('Notification event occurrence identity conflicts with its payload.');
            }
            $this->authority->verify('notification_event_occurrences.record_committed', $actor, [], $after, $reason);
            DB::table('communication_event_occurrences')->insert([
                'id' => $occurrence->value, 'definition_id' => $event->value,
                'definition_revision' => $expectedDefinitionRevision, 'code' => $definitionCode,
                'source' => $contract->source, 'producer' => $contract->producer, 'purpose' => $purpose,
                'context' => $contextJson, 'payload' => $payloadJson, 'occurred_at' => $occurredAt,
                'outcome' => $outcome, 'related_record_reference' => $relatedRecordReference,
                'correlation_reference' => $correlationReference, 'causation_reference' => $causationReference,
                'operation_reference' => $operationReference, 'actor_reference' => $actor->value,
                'reason' => $reason, 'recorded_at' => now(),
            ]);

            return $occurrence;
        }, 3);
    }

    private function validateInput(int $revision, string $outcome, string $reason): void
    {
        if ($revision < 1 || ! in_array($outcome, ['success', 'failure'], true)) {
            throw new InvalidArgumentException('Notification event occurrence input is unavailable.');
        }
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification event occurrence reason is invalid.');
        }
    }

    private function wasActiveAt(string $event, int $revision, CarbonImmutable $occurredAt): bool
    {
        $history = DB::table('communication_event_definition_history')
            ->where('event_definition_id', $event)
            ->where('recorded_at', '<=', $occurredAt->format('Y-m-d H:i:s.uP'))
            ->orderByDesc('recorded_at')->orderByDesc('revision')->first(['revision', 'to_state']);

        return $history !== null && DatabaseRow::integer($history, 'revision') === $revision
            && DatabaseRow::string($history, 'to_state') === NotificationEventDefinitionState::Active->value;
    }

    /** @return array{related_record_reference:?string,correlation_reference:?string,causation_reference:?string,operation_reference:?string} */
    private function references(?string $related, ?string $correlation, ?string $causation, ?string $operation): array
    {
        foreach ([$related, $correlation, $causation, $operation] as $reference) {
            if ($reference !== null && ($reference === '' || trim($reference) !== $reference || mb_strlen($reference) > 150
                || preg_match('/[\r\n\x00]/', $reference) === 1)) {
                throw new InvalidArgumentException('Notification event occurrence reference is unavailable.');
            }
        }

        return ['related_record_reference' => $related, 'correlation_reference' => $correlation,
            'causation_reference' => $causation, 'operation_reference' => $operation];
    }

    /** @param array<array-key,mixed> $value */
    private function jsonObject(array $value, string $message): string
    {
        if (array_is_list($value)) {
            throw new InvalidArgumentException($message);
        }
        try {
            return json_encode($this->sort($value), JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException($message, previous: $exception);
        }
    }

    /** @param array<array-key,mixed> $value
     * @return array<array-key,mixed>
     */
    private function sort(array $value): array
    {
        foreach ($value as $key => $nested) {
            if (is_array($nested)) {
                $value[$key] = array_is_list($nested)
                    ? array_map(fn (mixed $item): mixed => is_array($item) ? $this->sort($item) : $item, $nested)
                    : $this->sort($nested);
            }
        }
        ksort($value);

        return $value;
    }

    /** @return array<string,mixed> */
    private function decode(string $json): array
    {
        try {
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification event definition is corrupt.', previous: $exception);
        }
        if (! is_array($value)) {
            throw new InvalidArgumentException('Notification event definition is corrupt.');
        }
        $result = [];
        foreach ($value as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Notification event definition is corrupt.');
            }
            $result[$key] = $nested;
        }

        return $result;
    }

    /**
     * @param  array<string,mixed>  $after
     */
    private function sameOccurrence(object $existing, array $after, string $context, string $payload): bool
    {
        try {
            $existingTime = CarbonImmutable::parse(DatabaseRow::string($existing, 'occurred_at'));
            $requestedOccurredAt = $after['occurred_at'] ?? null;
            if (! is_string($requestedOccurredAt)) {
                return false;
            }
            $requestedTime = CarbonImmutable::parse($requestedOccurredAt);
        } catch (\Throwable) {
            return false;
        }

        return DatabaseRow::nullableString($existing, 'definition_id') === $after['definition_id']
            && DatabaseRow::nullableString($existing, 'code') === $after['code']
            && DatabaseRow::nullableString($existing, 'source') === $after['source']
            && DatabaseRow::nullableString($existing, 'producer') === $after['producer']
            && DatabaseRow::integer($existing, 'definition_revision') === $after['definition_revision']
            && DatabaseRow::nullableString($existing, 'purpose') === $after['purpose']
            && $this->sameJsonObject(DatabaseRow::nullableString($existing, 'context'), $context)
            && $this->sameJsonObject(DatabaseRow::nullableString($existing, 'payload'), $payload)
            && DatabaseRow::sameTimestamp($existingTime->toIso8601String(), $requestedTime)
            && DatabaseRow::nullableString($existing, 'outcome') === $after['outcome']
            && DatabaseRow::nullableString($existing, 'related_record_reference') === $after['related_record_reference']
            && DatabaseRow::nullableString($existing, 'correlation_reference') === $after['correlation_reference']
            && DatabaseRow::nullableString($existing, 'causation_reference') === $after['causation_reference']
            && DatabaseRow::nullableString($existing, 'operation_reference') === $after['operation_reference'];
    }

    private function sameJsonObject(?string $existing, string $requested): bool
    {
        if ($existing === null) {
            return false;
        }

        try {
            return $this->sort($this->decode($existing)) === $this->sort($this->decode($requested));
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
