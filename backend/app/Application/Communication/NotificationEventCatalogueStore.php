<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists development-registered event definitions without activating notification processing. */
final class NotificationEventCatalogueStore
{
    /** @var array<string,CanonicalIdentifier> */
    private array $registeredIds = [];

    public function __construct(private readonly AuthorityChangeGuard $authority) {}

    /**
     * Register only after the source-owned producer registry has authorized the
     * exact producer, source and event context. This remains a Draft operation.
     */
    public function registerValidated(
        NotificationEventProducerRegistry $producers,
        string $code,
        string $friendlyName,
        string $description,
        NotificationEventDefinitionContract $contract,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $producers->assertCanProduce($contract);

        return $this->register($code, $friendlyName, $description, $contract, $actor, $reason);
    }

    public function register(
        string $code,
        string $friendlyName,
        string $description,
        NotificationEventDefinitionContract $contract,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($code, $friendlyName, $description, $contract, $actor, $reason): CanonicalIdentifier {
            $this->validateMetadata($code, $friendlyName, $description, $reason);
            SecurityChangeFence::acquire();
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['notification-event:'.$code]);
            $definition = $contract->toArray();
            $definitionJson = $contract->canonicalJson();
            $existing = DB::table('communication_event_definitions')->where('code', $code)->lockForUpdate()->first();
            if ($existing !== null) {
                if (! is_string($existing->id ?? null) || ! is_string($existing->definition ?? null)
                    || ! is_string($existing->friendly_name ?? null) || ! is_string($existing->description ?? null)
                    || $existing->friendly_name !== $friendlyName || $existing->description !== $description
                    || $this->sort($this->decode($existing->definition)) !== $this->sort($this->decode($definitionJson))) {
                    throw new InvalidArgumentException('Notification event definition conflicts with its stable code.');
                }

                $registeredId = $this->registeredIds[$code] ?? null;
                if ($registeredId === null || $registeredId->value !== $existing->id) {
                    $registeredId = CanonicalIdentifier::fromString($existing->id);
                    $this->registeredIds[$code] = $registeredId;
                }

                return $registeredId;
            }
            $id = CanonicalIdentifier::generate();
            $after = ['id' => $id->value, 'code' => $code, 'friendly_name' => $friendlyName,
                'description' => $description, 'definition' => $definition,
                'state' => NotificationEventDefinitionState::Draft->value, 'revision' => 1];
            $this->authority->verify('notification_event_definitions.register', $actor, [], $after, $reason);
            DB::table('communication_event_definitions')->insert([
                'id' => $id->value, 'code' => $code, 'friendly_name' => $friendlyName,
                'description' => $description, 'definition' => $definitionJson,
                'state' => NotificationEventDefinitionState::Draft->value, 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->appendHistory($id->value, 1, 'registered', null,
                NotificationEventDefinitionState::Draft->value, $actor, $reason, $after);

            $this->registeredIds[$code] = $id;

            return $id;
        }, 3);
    }

    public function editDraft(
        CanonicalIdentifier $event,
        int $expectedRevision,
        string $friendlyName,
        string $description,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($event, $expectedRevision, $friendlyName, $description, $actor, $reason): int {
            $this->validateMetadata('event', $friendlyName, $description, $reason);
            SecurityChangeFence::acquire();
            $row = $this->lock($event);
            if ($row['revision'] !== $expectedRevision
                || NotificationEventDefinitionState::from($row['state']) !== NotificationEventDefinitionState::Draft) {
                throw new InvalidArgumentException('Notification event definition is unavailable or stale.');
            }
            $revision = $expectedRevision + 1;
            $after = [...$row, 'friendly_name' => $friendlyName, 'description' => $description, 'revision' => $revision];
            $this->authority->verify('notification_event_definitions.edit_draft', $actor, $row, $after, $reason);
            $this->appendHistory($row['id'], $revision, 'edited', $row['state'], $row['state'], $actor, $reason, $after);
            DB::table('communication_event_definitions')->where('id', $row['id'])->update([
                'friendly_name' => $friendlyName, 'description' => $description, 'revision' => $revision,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    /** Transition only the event definition; this never activates a policy or a delivery route. */
    /** @param array<string,mixed> $impactReview */
    public function transition(
        CanonicalIdentifier $event,
        int $expectedRevision,
        NotificationEventDefinitionState $next,
        array $impactReview,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($event, $expectedRevision, $next, $impactReview, $actor, $reason): int {
            $this->requireReason($reason);
            $this->validateImpactReview($impactReview);
            SecurityChangeFence::acquire();
            $row = $this->lock($event);
            $current = NotificationEventDefinitionState::from($row['state']);
            if ($row['revision'] !== $expectedRevision || ! $current->allowsTransitionTo($next)) {
                throw new InvalidArgumentException('Notification event definition transition is unavailable or stale.');
            }
            $revision = $expectedRevision + 1;
            $after = [...$row, 'state' => $next->value, 'revision' => $revision,
                'impact_review' => $impactReview];
            [$operation, $action] = match ($next) {
                NotificationEventDefinitionState::Active => ['notification_event_definitions.activate', 'activated'],
                NotificationEventDefinitionState::Inactive => ['notification_event_definitions.deactivate', 'deactivated'],
                NotificationEventDefinitionState::Archived => ['notification_event_definitions.archive', 'archived'],
                NotificationEventDefinitionState::Draft => throw new InvalidArgumentException(
                    'Notification event definition transition is unavailable.'),
            };
            $this->authority->verify($operation, $actor, $row, $after, $reason);
            $this->appendHistory($row['id'], $revision, $action, $current->value, $next->value,
                $actor, $reason, $after);
            DB::table('communication_event_definitions')->where('id', $row['id'])->update([
                'state' => $next->value, 'revision' => $revision, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    /** @return list<array<string,mixed>> */
    public function history(CanonicalIdentifier $event, CanonicalIdentifier $actor, string $reason): array
    {
        return DB::transaction(function () use ($event, $actor, $reason): array {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->lock($event);
            $this->authority->verify('notification_event_definitions.view_history', $actor, [],
                ['event_id' => $event->value], $reason);

            return array_values(DB::table('communication_event_definition_history')->where('event_definition_id', $event->value)
                ->orderBy('revision')->get()->map(function (object $row): array {
                    if (! is_numeric($row->revision ?? null) || ! is_string($row->action ?? null)
                        || ! is_string($row->to_state ?? null) || ! is_string($row->actor_reference ?? null)
                        || ! is_string($row->reason ?? null) || ! is_string($row->snapshot ?? null)) {
                        throw new InvalidArgumentException('Notification event definition history is corrupt.');
                    }
                    $from = $row->from_state ?? null;
                    if ($from !== null && ! is_string($from)) {
                        throw new InvalidArgumentException('Notification event definition history is corrupt.');
                    }

                    return ['revision' => (int) $row->revision, 'action' => $row->action, 'from_state' => $from,
                        'to_state' => $row->to_state, 'actor_reference' => $row->actor_reference,
                        'reason' => $row->reason, 'snapshot' => $this->decode($row->snapshot)];
                })->all());
        }, 3);
    }

    /** @return array{id:string,code:string,friendly_name:string,description:string,definition:array<string,mixed>,state:string,revision:int} */
    private function lock(CanonicalIdentifier $event): array
    {
        $row = DB::table('communication_event_definitions')->where('id', $event->value)->lockForUpdate()->first();
        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->code ?? null)
            || ! is_string($row->friendly_name ?? null) || ! is_string($row->description ?? null)
            || ! is_string($row->definition ?? null) || ! is_string($row->state ?? null)
            || ! is_numeric($row->revision ?? null)) {
            throw new InvalidArgumentException('Notification event definition is unavailable.');
        }

        return ['id' => $row->id, 'code' => $row->code, 'friendly_name' => $row->friendly_name,
            'description' => $row->description, 'definition' => $this->decode($row->definition),
            'state' => $row->state, 'revision' => (int) $row->revision];
    }

    /** @param array<string,mixed> $snapshot */
    private function appendHistory(string $event, int $revision, string $action, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_event_definition_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'event_definition_id' => $event,
            'revision' => $revision, 'action' => $action, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
    }

    private function validateMetadata(string $code, string $friendlyName, string $description, string $reason): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $code) !== 1
            || $friendlyName === '' || trim($friendlyName) !== $friendlyName || mb_strlen($friendlyName) > 150
            || $description === '' || trim($description) !== $description || mb_strlen($description) > 500) {
            throw new InvalidArgumentException('Notification event metadata is invalid.');
        }
        $this->requireReason($reason);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification event operation reason is invalid.');
        }
    }

    /** @param array<array-key,mixed> $impactReview */
    private function validateImpactReview(array $impactReview): void
    {
        if ($impactReview === [] || array_is_list($impactReview) || $this->containsProtectedKey($impactReview)) {
            throw new InvalidArgumentException('Notification event impact review is unavailable.');
        }
    }

    /** @param array<array-key,mixed> $value */
    private function containsProtectedKey(array $value): bool
    {
        foreach ($value as $key => $nested) {
            if (is_string($key) && in_array(strtolower($key), ['access_key', 'api_key', 'authorization', 'bearer',
                'client_secret', 'credential', 'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook'], true)) {
                return true;
            }
            if (is_array($nested) && $this->containsProtectedKey($nested)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> */
    private function decode(string $json): array
    {
        try {
            $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification event definition is corrupt.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Notification event definition is corrupt.');
        }
        foreach ($decoded as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Notification event definition is corrupt.');
            }
        }

        return $decoded;
    }

    /** @param array<array-key,mixed> $value
     * @return array<array-key,mixed>
     */
    private function sort(array $value): array
    {
        foreach ($value as $key => $nested) {
            if (is_array($nested) && ! array_is_list($nested)) {
                $value[$key] = $this->sort($nested);
            } elseif (is_array($nested)) {
                $value[$key] = array_map(fn (mixed $item): mixed => is_array($item) && ! array_is_list($item)
                    ? $this->sort($item) : $item, $nested);
            }
        }
        ksort($value);

        return $value;
    }
}
