<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Provider-neutral Draft policy configuration; it contains references, never executable code or credentials. */
final readonly class NotificationPolicyConfiguration
{
    /** @param array<string,mixed> $applicability
     * @param array<string,mixed> $condition
     */
    public function __construct(
        public CanonicalIdentifier $eventDefinition,
        public int $eventDefinitionRevision,
        public string $purpose,
        public array $applicability,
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
        $this->validateApplicability($applicability);
        $this->validateCondition($condition);
    }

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

    /** @param array<string,mixed> $value */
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

    /** @param array<string,mixed> $value */
    private function validateApplicability(array $value): void
    {
        if (array_is_list($value) || ! is_string($value['mode'] ?? null)
            || ! in_array($value['mode'], ['self', 'selected_entities', 'current_snapshot', 'current_future_dynamic'], true)
            || $this->containsProtectedKey($value)) {
            throw new InvalidArgumentException('Notification policy applicability is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function validateCondition(array $value): void
    {
        if (array_is_list($value) || ! is_string($value['mode'] ?? null)
            || ! in_array($value['mode'], ['unconditional', 'conditional'], true)
            || $this->containsProtectedKey($value)) {
            throw new InvalidArgumentException('Notification policy condition is unavailable.');
        }
        if ($value['mode'] === 'unconditional' && count($value) !== 1) {
            throw new InvalidArgumentException('Unconditional notification policy cannot contain an expression.');
        }
        if ($value['mode'] === 'conditional' && (! isset($value['expression'])
            || ! is_array($value['expression']) || array_is_list($value['expression']) || $value['expression'] === [])) {
            throw new InvalidArgumentException('Conditional notification policy requires a registered expression.');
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

        return $value;
    }

    private static function integer(mixed $value): int
    {
        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.');
        }

        return (int) $value;
    }
}
