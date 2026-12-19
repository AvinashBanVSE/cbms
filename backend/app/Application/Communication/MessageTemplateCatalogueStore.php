<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Provider-neutral logical template lifecycle. It does not render or dispatch messages. */
final class MessageTemplateCatalogueStore
{
    /** @var array<string,string> */
    private const TRANSITION_ACTIONS = ['active' => 'activated', 'inactive' => 'deactivated', 'archived' => 'archived'];

    /** @param array<string,mixed> $applicability */
    public function register(
        string $namespace,
        string $code,
        string $friendlyName,
        string $description,
        array $applicability,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($namespace, $code, $friendlyName, $description, $applicability, $actor, $reason): CanonicalIdentifier {
            $this->validateIdentity($namespace, $code, $friendlyName, $description, $reason);
            $applicabilityJson = $this->object($applicability);
            SecurityChangeFence::acquire();
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['message-template:'.$namespace.':'.$code]);
            if (DB::table('communication_message_templates')->where('namespace', $namespace)->where('code', $code)->exists()) {
                throw new InvalidArgumentException('Message template identity is unavailable.');
            }
            $id = CanonicalIdentifier::generate();
            $after = ['id' => $id->value, 'namespace' => $namespace, 'code' => $code,
                'friendly_name' => $friendlyName, 'description' => $description,
                'applicability' => $applicability, 'state' => LogicalMessageTemplateState::Draft->value, 'revision' => 1];
            $this->authority->verify('message_templates.register', $actor, [], $after, $reason);
            DB::table('communication_message_templates')->insert([
                ...$after, 'applicability' => $applicabilityJson, 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->appendHistory($id->value, 1, 'registered', null, LogicalMessageTemplateState::Draft->value,
                $actor, $reason, $after);

            return $id;
        }, 3);
    }

    /** @param array<string,mixed> $applicability */
    public function editDraft(
        CanonicalIdentifier $template,
        int $expectedRevision,
        string $friendlyName,
        string $description,
        array $applicability,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($template, $expectedRevision, $friendlyName, $description, $applicability, $actor, $reason): int {
            $this->validateIdentity('draft', 'draft', $friendlyName, $description, $reason);
            $applicabilityJson = $this->object($applicability);
            SecurityChangeFence::acquire();
            $row = $this->lock($template);
            if ($row['revision'] !== $expectedRevision || ! LogicalMessageTemplateState::from($row['state'])->allowsDraftMetadataEdit()) {
                throw new InvalidArgumentException('Message template is unavailable or stale.');
            }
            $revision = $expectedRevision + 1;
            $after = ['id' => $row['id'], 'namespace' => $row['namespace'], 'code' => $row['code'],
                'friendly_name' => $friendlyName, 'description' => $description, 'applicability' => $applicability,
                'state' => $row['state'], 'revision' => $revision];
            $this->authority->verify('message_templates.edit_draft', $actor, $this->snapshot($row), $after, $reason);
            $this->appendHistory($row['id'], $revision, 'edited', $row['state'], $row['state'], $actor, $reason, $after);
            DB::table('communication_message_templates')->where('id', $row['id'])->update([
                'friendly_name' => $friendlyName, 'description' => $description, 'applicability' => $applicabilityJson,
                'revision' => $revision, 'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    public function transition(
        CanonicalIdentifier $template,
        int $expectedRevision,
        LogicalMessageTemplateState $next,
        CanonicalIdentifier $actor,
        string $reason,
        ?CanonicalIdentifier $applicabilityReference = null,
        ?CanonicalIdentifier $validationReference = null,
        ?CanonicalIdentifier $impactReviewReference = null,
    ): int {
        return DB::transaction(function () use ($template, $expectedRevision, $next, $actor, $reason,
            $applicabilityReference, $validationReference, $impactReviewReference): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = $this->lock($template);
            $current = LogicalMessageTemplateState::from($row['state']);
            if ($row['revision'] !== $expectedRevision || ! $current->allowsTransitionTo($next)) {
                throw new InvalidArgumentException('Message template transition is unavailable or stale.');
            }
            if (in_array($next, [LogicalMessageTemplateState::Active], true)
                && ($applicabilityReference === null || $validationReference === null || $impactReviewReference === null)) {
                throw new InvalidArgumentException('Message template activation evidence is unavailable.');
            }
            if (in_array($next, [LogicalMessageTemplateState::Inactive, LogicalMessageTemplateState::Archived], true)
                && $impactReviewReference === null) {
                throw new InvalidArgumentException('Message template lifecycle impact evidence is unavailable.');
            }
            $revision = $expectedRevision + 1;
            $after = [...$this->snapshot($row), 'state' => $next->value, 'revision' => $revision,
                'applicability_reference' => $applicabilityReference?->value,
                'validation_reference' => $validationReference?->value,
                'impact_review_reference' => $impactReviewReference?->value];
            $operation = match ($next) {
                LogicalMessageTemplateState::Active => 'message_templates.activate',
                LogicalMessageTemplateState::Inactive => 'message_templates.deactivate',
                LogicalMessageTemplateState::Archived => 'message_templates.archive',
                LogicalMessageTemplateState::Draft => throw new InvalidArgumentException('Message template transition is unavailable.'),
            };
            $this->authority->verify($operation, $actor, $this->snapshot($row), $after, $reason);
            $action = self::TRANSITION_ACTIONS[$next->value];
            $historySnapshot = [...$this->snapshotWithState($row, $next, $revision),
                'applicability_reference' => $applicabilityReference?->value,
                'validation_reference' => $validationReference?->value,
                'impact_review_reference' => $impactReviewReference->value];
            $this->appendHistory($row['id'], $revision, $action, $current->value, $next->value, $actor, $reason,
                $historySnapshot);
            DB::table('communication_message_templates')->where('id', $row['id'])->update([
                'state' => $next->value, 'revision' => $revision, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    /** @return list<array<string,mixed>> */
    public function history(CanonicalIdentifier $template, CanonicalIdentifier $actor, string $reason): array
    {
        return DB::transaction(function () use ($template, $actor, $reason): array {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->lock($template);
            $this->authority->verify('message_templates.view_history', $actor, [], ['template_id' => $template->value], $reason);

            $rows = DB::table('communication_message_template_history')->where('template_id', $template->value)
                ->orderBy('revision')->get()->map(function (object $row): array {
                    $revision = $row->revision ?? null;
                    if (! is_int($revision) && (! is_string($revision) || ! ctype_digit($revision))) {
                        throw new InvalidArgumentException('Message template history is corrupt.');
                    }
                    $action = $row->action ?? null;
                    $toState = $row->to_state ?? null;
                    $actorReference = $row->actor_reference ?? null;
                    $entryReason = $row->reason ?? null;
                    $snapshot = $row->snapshot ?? null;
                    if (! is_string($action) || ! is_string($toState) || ! is_string($actorReference)
                        || ! is_string($entryReason) || ! is_string($snapshot)) {
                        throw new InvalidArgumentException('Message template history is corrupt.');
                    }
                    $from = $row->from_state ?? null;
                    if ($from !== null && ! is_string($from)) {
                        throw new InvalidArgumentException('Message template history is corrupt.');
                    }

                    return ['revision' => (int) $revision, 'action' => $action, 'from_state' => $from,
                        'to_state' => $toState, 'actor_reference' => $actorReference,
                        'reason' => $entryReason, 'snapshot' => $this->decode($snapshot)];
                })->all();

            return array_values($rows);
        }, 3);
    }

    public function __construct(private readonly AuthorityChangeGuard $authority) {}

    /** @return array{id:string,namespace:string,code:string,friendly_name:string,description:string,applicability:string,state:string,revision:int} */
    private function lock(CanonicalIdentifier $template): array
    {
        $row = DB::table('communication_message_templates')->where('id', $template->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Message template is unavailable.');
        }
        $id = $row->id ?? null;
        $namespace = $row->namespace ?? null;
        $code = $row->code ?? null;
        $friendlyName = $row->friendly_name ?? null;
        $description = $row->description ?? null;
        $applicability = $row->applicability ?? null;
        $state = $row->state ?? null;
        if (! is_string($id) || ! is_string($namespace) || ! is_string($code) || ! is_string($friendlyName)
            || ! is_string($description) || ! is_string($applicability) || ! is_string($state)) {
            throw new InvalidArgumentException('Message template record is corrupt.');
        }
        $revision = $row->revision ?? null;
        if (! is_int($revision) && (! is_string($revision) || ! ctype_digit($revision))) {
            throw new InvalidArgumentException('Message template record is corrupt.');
        }

        return ['id' => $id, 'namespace' => $namespace, 'code' => $code,
            'friendly_name' => $friendlyName, 'description' => $description,
            'applicability' => $applicability, 'state' => $state, 'revision' => (int) $revision];
    }

    /**
     * @param  array{id:string,namespace:string,code:string,friendly_name:string,description:string,applicability:string,state:string,revision:int}  $row
     * @return array<string,mixed>
     */
    private function snapshot(array $row): array
    {
        return ['id' => $row['id'], 'namespace' => $row['namespace'], 'code' => $row['code'],
            'friendly_name' => $row['friendly_name'], 'description' => $row['description'],
            'applicability' => $this->decode($row['applicability']), 'state' => $row['state'],
            'revision' => $row['revision']];
    }

    /**
     * @param  array{id:string,namespace:string,code:string,friendly_name:string,description:string,applicability:string,state:string,revision:int}  $row
     * @return array<string,mixed>
     */
    private function snapshotWithState(array $row, LogicalMessageTemplateState $state, int $revision): array
    {
        return [...$this->snapshot($row), 'state' => $state->value, 'revision' => $revision];
    }

    /** @param array<string,mixed> $snapshot */
    private function appendHistory(string $template, int $revision, string $action, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_message_template_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'template_id' => $template, 'revision' => $revision,
            'action' => $action, 'from_state' => $from, 'to_state' => $to, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    private function validateIdentity(string $namespace, string $code, string $friendlyName, string $description, string $reason): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $namespace) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $code) !== 1
            || $friendlyName === '' || trim($friendlyName) !== $friendlyName || mb_strlen($friendlyName) > 150
            || $description === '' || trim($description) !== $description || mb_strlen($description) > 500) {
            throw new InvalidArgumentException('Message template metadata is invalid.');
        }
        $this->requireReason($reason);
    }

    /** @param array<string,mixed> $value */
    private function object(array $value): string
    {
        try {
            $encoded = json_encode($value, JSON_THROW_ON_ERROR);
            $normalized = json_decode($encoded, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Message template applicability is invalid.', previous: $exception);
        }
        if (! is_array($normalized) || array_is_list($normalized) || $this->containsProtectedKey($normalized)) {
            throw new InvalidArgumentException('Message template applicability is invalid.');
        }

        return $encoded;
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
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Message template history is corrupt.', previous: $exception);
        }
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException('Message template history is corrupt.');
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Message template history is corrupt.');
            }
            $result[$key] = $item;
        }

        return $result;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || strlen($reason) > 500) {
            throw new InvalidArgumentException('Message template operation reason is invalid.');
        }
    }
}
