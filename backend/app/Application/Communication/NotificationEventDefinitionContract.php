<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;
use JsonException;

/** Development-registered, provider-neutral contract for one notification event definition. */
final readonly class NotificationEventDefinitionContract
{
    /** @var list<string> */
    public array $contexts;

    /** @var array<string,array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool}> */
    public array $fields;

    /** @var list<string> */
    public array $conditionFields;

    /** @var list<string> */
    public array $recipientCapabilities;

    /** @var array<string,array{selector_family:string,context:string,purpose:string,eligibility:string,data_access:string,event_time_basis:string}> */
    public array $recipientCapabilityInventory;

    /** @var list<string> */
    public array $templateFields;

    /** @var list<string> */
    public array $consumers;

    /** @var list<string> */
    public array $purposes;

    public string $source;

    public string $producer;

    /** @param array<array-key,mixed> $contexts
     * @param  array<array-key,mixed>  $fields
     * @param  array<array-key,mixed>  $conditionFields
     * @param  array<array-key,mixed>  $recipientCapabilities
     * @param  array<array-key,mixed>  $templateFields
     * @param  array<array-key,mixed>  $consumers
     * @param  array<array-key,mixed>  $purposes
     * @param  array<array-key,mixed>  $recipientCapabilityInventory
     */
    public function __construct(
        string $source,
        string $producer,
        array $contexts,
        array $fields,
        array $conditionFields,
        array $recipientCapabilities,
        array $templateFields,
        array $consumers,
        array $purposes,
        public string $classification,
        array $recipientCapabilityInventory = [],
    ) {
        $this->source = self::identifier($source, 'Event source');
        $this->producer = self::identifier($producer, 'Event producer');
        $this->contexts = self::identifiers($contexts, 'Event contexts', requireOne: true);
        $this->fields = self::fields($fields);
        $this->conditionFields = self::identifiers($conditionFields, 'Event condition fields');
        $this->recipientCapabilities = self::identifiers($recipientCapabilities, 'Event recipient capabilities');
        $this->recipientCapabilityInventory = self::recipientCapabilityInventory(
            $recipientCapabilityInventory, $this->recipientCapabilities,
        );
        $this->templateFields = self::identifiers($templateFields, 'Event template fields');
        $this->consumers = self::identifiers($consumers, 'Event consumers');
        $this->purposes = self::identifiers($purposes, 'Event purposes', requireOne: true);
        if (! in_array($classification, ['normal', 'sensitive'], true)) {
            throw new InvalidArgumentException('Event classification is unavailable.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        $result = [
            'source' => $this->source,
            'producer' => $this->producer,
            'contexts' => $this->contexts,
            'fields' => $this->fields,
            'condition_fields' => $this->conditionFields,
            'recipient_capabilities' => $this->recipientCapabilities,
            'template_fields' => $this->templateFields,
            'consumers' => $this->consumers,
            'purposes' => $this->purposes,
            'classification' => $this->classification,
        ];
        if ($this->recipientCapabilityInventory !== []) {
            $result['recipient_capability_inventory'] = $this->recipientCapabilityInventory;
        }

        return $result;
    }

    public function canonicalJson(): string
    {
        try {
            return json_encode(self::sort($this->toArray()), JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Event definition contract is unavailable.', previous: $exception);
        }
    }

    /** Validate the minimal event-time contract before durable occurrence capture. */
    /** @param array<array-key,mixed> $context
     * @param  array<array-key,mixed>  $payload
     */
    public function validateOccurrence(string $purpose, array $context, array $payload): void
    {
        $contextReference = $context['reference'] ?? null;
        if (! in_array($purpose, $this->purposes, true) || array_is_list($context)
            || count($context) !== 2 || array_diff(array_keys($context), ['type', 'reference']) !== []
            || ! is_string($context['type'] ?? null) || ! in_array($context['type'], $this->contexts, true)
            || ! is_string($contextReference) || $contextReference === '' || trim($contextReference) !== $contextReference
            || mb_strlen($contextReference) > 150 || preg_match('/[\r\n\x00]/', $contextReference) === 1
            || self::containsProtectedKey($context)) {
            throw new InvalidArgumentException('Event occurrence context is unavailable.');
        }
        if (array_is_list($payload) || self::containsProtectedKey($payload)) {
            throw new InvalidArgumentException('Event occurrence payload is unavailable.');
        }
        foreach ($payload as $name => $value) {
            if (! is_string($name) || ! isset($this->fields[$name])) {
                throw new InvalidArgumentException('Event occurrence payload is unavailable.');
            }
            $field = $this->fields[$name];
            if (! in_array($purpose, $field['allowed_purposes'], true) || ! self::accepts($field['type'], $value)) {
                throw new InvalidArgumentException('Event occurrence payload is unavailable.');
            }
        }
        foreach ($this->fields as $name => $field) {
            if ($field['required'] && (! array_key_exists($name, $payload)
                || ! in_array($purpose, $field['allowed_purposes'], true))) {
                throw new InvalidArgumentException('Event occurrence payload is unavailable.');
            }
        }
    }

    /** @param array<string,mixed> $value */
    public static function fromArray(array $value): self
    {
        return new self(
            self::string($value['source'] ?? null),
            self::string($value['producer'] ?? null),
            self::arrayValue($value['contexts'] ?? null),
            self::arrayValue($value['fields'] ?? null),
            self::arrayValue($value['condition_fields'] ?? null),
            self::arrayValue($value['recipient_capabilities'] ?? null),
            self::arrayValue($value['template_fields'] ?? null),
            self::arrayValue($value['consumers'] ?? null),
            self::arrayValue($value['purposes'] ?? null),
            self::string($value['classification'] ?? null),
            self::arrayValue($value['recipient_capability_inventory'] ?? []),
        );
    }

    public function validateRecipientCapability(string $capability, string $purpose): void
    {
        if (! in_array($capability, $this->recipientCapabilities, true)) {
            throw new InvalidArgumentException('Notification policy references an unregistered event capability.');
        }
        if ($this->recipientCapabilityInventory === []) {
            return;
        }
        $definition = $this->recipientCapabilityInventory[$capability] ?? null;
        if ($definition === null || $definition['purpose'] !== $purpose) {
            throw new InvalidArgumentException('Notification policy recipient capability is not applicable.');
        }
    }

    /** Validate only registered condition facts; missing keys remain distinguishable to the evaluator. */
    /** @param array<array-key,mixed> $facts */
    public function validateConditionFacts(string $purpose, array $facts): void
    {
        if (($facts !== [] && array_is_list($facts)) || self::containsProtectedKey($facts)) {
            throw new InvalidArgumentException('Notification condition facts are unavailable.');
        }
        foreach ($facts as $field => $value) {
            if (! is_string($field) || ! in_array($field, $this->conditionFields, true)
                || ! isset($this->fields[$field]) || ! in_array($purpose, $this->fields[$field]['allowed_purposes'], true)
                || ($value !== null && ! self::accepts($this->fields[$field]['type'], $value))) {
                throw new InvalidArgumentException('Notification condition facts are unavailable.');
            }
        }
    }

    private static function identifier(string $value, string $label): string
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function identifiers(array $values, string $label, bool $requireOne = false): array
    {
        if (! array_is_list($values) || ($requireOne && $values === [])) {
            throw new InvalidArgumentException($label.' are unavailable.');
        }
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException($label.' are unavailable.');
            }
            $result[] = self::identifier($value, $label);
        }
        $result = array_values(array_unique($result));
        sort($result);
        if ($requireOne && $result === []) {
            throw new InvalidArgumentException($label.' are unavailable.');
        }

        return $result;
    }

    /** @param array<array-key,mixed> $fields
     * @return array<string,array{type:string,classification:string,source:string,allowed_purposes:list<string>,required:bool}>
     */
    private static function fields(array $fields): array
    {
        if (array_is_list($fields)) {
            throw new InvalidArgumentException('Event fields are unavailable.');
        }
        $types = ['boolean', 'integer', 'decimal', 'monetary', 'text', 'enum', 'date', 'datetime',
            'duration', 'uuid', 'reference', 'collection'];
        $result = [];
        foreach ($fields as $name => $definition) {
            if (! is_string($name) || preg_match('/^[a-z][a-z0-9_.]{0,99}$/D', $name) !== 1
                || ! is_array($definition) || array_is_list($definition)) {
                throw new InvalidArgumentException('Event fields are unavailable.');
            }
            $type = $definition['type'] ?? null;
            $classification = $definition['classification'] ?? null;
            $source = $definition['source'] ?? null;
            $purposes = $definition['allowed_purposes'] ?? null;
            $required = $definition['required'] ?? false;
            if (! is_string($type) || ! in_array($type, $types, true)
                || ! is_string($classification) || ! in_array($classification, ['normal', 'sensitive'], true)
                || ! is_string($source) || ! is_bool($required) || ! is_array($purposes)) {
                throw new InvalidArgumentException('Event field contract is unavailable.');
            }
            $normalizedPurposes = self::identifiers($purposes, 'Event field purposes', requireOne: true);
            if (self::containsProtectedKey($name) || self::containsProtectedKey($definition)) {
                throw new InvalidArgumentException('Event field contract is unavailable.');
            }
            $result[$name] = ['type' => $type, 'classification' => $classification,
                'source' => self::identifier($source, 'Event field source'),
                'allowed_purposes' => $normalizedPurposes, 'required' => $required];
        }
        ksort($result);

        return $result;
    }

    /** @param array<array-key,mixed> $inventory
     * @param  list<string>  $capabilities
     * @return array<string,array{selector_family:string,context:string,purpose:string,eligibility:string,data_access:string,event_time_basis:string}>
     */
    private static function recipientCapabilityInventory(array $inventory, array $capabilities): array
    {
        if ($inventory === []) {
            return [];
        }
        if (array_is_list($inventory) || array_diff(array_keys($inventory), $capabilities) !== []
            || array_diff($capabilities, array_keys($inventory)) !== []) {
            throw new InvalidArgumentException('Event recipient capability inventory is unavailable.');
        }
        $result = [];
        foreach ($inventory as $code => $definition) {
            if (! is_string($code) || ! is_array($definition) || array_is_list($definition)) {
                throw new InvalidArgumentException('Event recipient capability inventory is unavailable.');
            }
            $contract = NotificationRecipientCapabilityContract::fromArray($code, self::map($definition));
            $result[$code] = $contract->toArray();
        }
        ksort($result);

        return $result;
    }

    /** @param array<array-key,mixed> $value */
    private static function containsProtectedKey(string|array $value): bool
    {
        if (is_string($value)) {
            return in_array(strtolower($value), ['access_key', 'api_key', 'authorization', 'bearer',
                'client_secret', 'credential', 'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook'], true);
        }
        foreach ($value as $key => $nested) {
            if (is_string($key) && self::containsProtectedKey($key)) {
                return true;
            }
            if (is_array($nested) && self::containsProtectedKey($nested)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<array-key,mixed> $value
     * @return array<array-key,mixed>
     */
    private static function sort(array $value): array
    {
        foreach ($value as $key => $nested) {
            if (is_array($nested)) {
                $value[$key] = array_is_list($nested)
                    ? array_map(static fn (mixed $item): mixed => is_array($item) ? self::sort($item) : $item, $nested)
                    : self::sort($nested);
            }
        }
        ksort($value);

        return $value;
    }

    /** @param array<array-key,mixed> $value
     * @return array<string,mixed>
     */
    private static function map(array $value): array
    {
        $result = [];
        foreach ($value as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Event definition contract is unavailable.');
            }
            $result[$key] = $nested;
        }

        return $result;
    }

    private static function string(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Event definition contract is unavailable.');
        }

        return $value;
    }

    private static function accepts(string $type, mixed $value): bool
    {
        return match ($type) {
            'boolean' => is_bool($value),
            'integer', 'duration' => is_int($value),
            'decimal', 'monetary' => (is_int($value) || (is_string($value)
                && preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $value) === 1)),
            'text', 'enum', 'date', 'datetime', 'uuid', 'reference' => is_string($value),
            'collection' => is_array($value),
            default => false,
        };
    }

    /** @return array<array-key,mixed> */
    private static function arrayValue(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Event definition contract is unavailable.');
        }

        return $value;
    }
}
