<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Provider-neutral Draft policy configuration; it contains references, never executable code or credentials. */
final readonly class NotificationPolicyConfiguration
{
    /** @param array<string,mixed> $applicability
     * @param  array<string,mixed>  $condition
     */
    public function __construct(
        public CanonicalIdentifier $eventDefinition,
        public int $eventDefinitionRevision,
        public string $purpose,
        array $applicability,
        public string $governanceMode,
        public string $recipientCapability,
        public array $condition,
        public CanonicalIdentifier $channelCatalogue,
        public CanonicalIdentifier $messageTemplate,
        public string $timing,
    ) {
        if ($eventDefinitionRevision < 1 || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1
            || ! in_array($governanceMode, ['independent', 'inherited_default', 'centrally_managed'], true)
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $recipientCapability) !== 1
            || ! in_array($timing, ['immediate', 'scheduled', 'reminder', 'digest'], true)) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.');
        }
        $this->applicability = $this->normalizeApplicability($applicability);
        $this->validateCondition($condition);
    }

    /** @var array<string,mixed> */
    public readonly array $applicability;

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'event_definition_id' => $this->eventDefinition->value,
            'event_definition_revision' => $this->eventDefinitionRevision,
            'purpose' => $this->purpose,
            'applicability' => $this->applicability,
            'governance_mode' => $this->governanceMode,
            'recipient_capability' => $this->recipientCapability,
            'condition' => $this->condition,
            'channel_catalogue_id' => $this->channelCatalogue->value,
            'message_template_id' => $this->messageTemplate->value,
            'timing' => $this->timing,
        ];
    }

    /** @param array<array-key,mixed> $value */
    public static function fromArray(array $value): self
    {
        if (! is_string($value['event_definition_id'] ?? null)
            || ! is_string($value['channel_catalogue_id'] ?? null)
            || ! is_string($value['message_template_id'] ?? null)) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.');
        }

        return new self(
            CanonicalIdentifier::fromString($value['event_definition_id']),
            self::integer($value['event_definition_revision'] ?? null),
            self::string($value['purpose'] ?? null),
            self::arrayValue($value['applicability'] ?? null),
            self::string($value['governance_mode'] ?? null),
            self::string($value['recipient_capability'] ?? null),
            self::arrayValue($value['condition'] ?? null),
            CanonicalIdentifier::fromString($value['channel_catalogue_id']),
            CanonicalIdentifier::fromString($value['message_template_id']),
            self::string($value['timing'] ?? null),
        );
    }

    /**
     * Keep membership explicit in the persisted policy version. A mode by itself
     * cannot authorize selected, snapshot or future-inclusive coverage.
     *
     * @param  array<string,mixed>  $value
     * @return array<string,mixed>
     */
    private function normalizeApplicability(array $value): array
    {
        $mode = $value['mode'] ?? null;
        if (! is_string($mode) || ! in_array($mode, ['self', 'selected_entities', 'current_snapshot', 'current_future_dynamic'], true)
            || $this->containsProtectedKey($value)) {
            throw new InvalidArgumentException('Notification policy applicability is unavailable.');
        }

        if ($mode === 'self') {
            if (count($value) !== 1) {
                throw new InvalidArgumentException('Self notification applicability cannot carry membership targets.');
            }

            return ['mode' => $mode];
        }

        if ($mode === 'current_future_dynamic') {
            if (count($value) !== 2 || ! is_string($value['membership_reference'] ?? null)) {
                throw new InvalidArgumentException('Dynamic notification applicability requires a membership reference.');
            }

            try {
                CanonicalIdentifier::fromString($value['membership_reference']);
            } catch (InvalidArgumentException $exception) {
                throw new InvalidArgumentException('Dynamic notification applicability requires a canonical membership reference.', previous: $exception);
            }

            return ['mode' => $mode, 'membership_reference' => $value['membership_reference']];
        }

        if (count($value) !== 2 || ! is_array($value['entity_ids']) || ! array_is_list($value['entity_ids'])
            || $value['entity_ids'] === []) {
            throw new InvalidArgumentException('Selected notification applicability requires entity identifiers.');
        }

        $entityIds = [];
        foreach ($value['entity_ids'] as $entityId) {
            if (! is_string($entityId)) {
                throw new InvalidArgumentException('Notification applicability entity identifiers are unavailable.');
            }

            try {
                $entityIds[] = CanonicalIdentifier::fromString($entityId)->value;
            } catch (InvalidArgumentException $exception) {
                throw new InvalidArgumentException('Notification applicability entity identifiers are unavailable.', previous: $exception);
            }
        }
        $normalized = array_values(array_unique($entityIds));
        sort($normalized, SORT_STRING);
        if (count($normalized) !== count($entityIds)) {
            throw new InvalidArgumentException('Notification applicability entity identifiers must be unique.');
        }

        return ['mode' => $mode, 'entity_ids' => $normalized];
    }

    /** @param array<string,mixed> $value */
    private function validateCondition(array $value): void
    {
        NotificationConditionExpression::validateShape($value);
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

    private static function string(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.');
        }

        return $value;
    }

    /** @return array<string,mixed> */
    private static function arrayValue(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.');
        }

        $result = [];
        foreach ($value as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Notification policy configuration is unavailable.');
            }
            $result[$key] = $nested;
        }

        return $result;
    }

    private static function integer(mixed $value): int
    {
        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.');
        }

        return (int) $value;
    }
}
