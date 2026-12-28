<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Event identities are development registered; durable capture and dispatch follow at GF-01C. */
final class EventRegistry
{
    /** @var array<string, string> */
    private array $owners = [];

    /** @var array<string,array<string,mixed>> */
    private array $payloadContracts = [];

    /** @param array<array-key,mixed>|null $payloadContract */
    public function register(string $event, string $owner, ?array $payloadContract = null): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $event) !== 1 || $owner === '') {
            throw new InvalidArgumentException('Invalid event registration.');
        }
        if (isset($this->owners[$event]) && $this->owners[$event] !== $owner) {
            throw new InvalidArgumentException('Conflicting event registration.');
        }
        if ($payloadContract !== null) {
            if ($payloadContract === [] || array_is_list($payloadContract)) {
                throw new InvalidArgumentException('Invalid event payload contract.');
            }
            $validContract = [];
            foreach ($payloadContract as $field => $rule) {
                if (! is_string($field) || preg_match('/^[a-z][a-z0-9_]*$/D', $field) !== 1) {
                    throw new InvalidArgumentException('Invalid event payload contract.');
                }
                $validRule = is_string($rule) && in_array($rule, ['uuidv7', 'uuidv7_list', 'non_empty_string'], true);
                if (is_array($rule) && $rule !== [] && array_is_list($rule)) {
                    $allowedValues = [];
                    $seen = [];
                    foreach ($rule as $allowedValue) {
                        if (! is_string($allowedValue) || $allowedValue === '' || isset($seen[$allowedValue])) {
                            throw new InvalidArgumentException('Invalid event payload contract.');
                        }
                        $allowedValues[] = $allowedValue;
                        $seen[$allowedValue] = true;
                    }
                    $rule = $allowedValues;
                    $validRule = true;
                }
                if (! $validRule) {
                    throw new InvalidArgumentException('Invalid event payload contract.');
                }
                $validContract[$field] = $rule;
            }
            if (isset($this->payloadContracts[$event]) && $this->payloadContracts[$event] !== $validContract) {
                throw new InvalidArgumentException('Conflicting event payload contract.');
            }
            $this->payloadContracts[$event] = $validContract;
        }
        $this->owners[$event] = $owner;
    }

    /** @param array<string,mixed> $payload */
    public function assertPayload(string $event, array $payload): void
    {
        $contract = $this->payloadContracts[$event] ?? null;
        if ($contract === null) {
            return;
        }
        $fields = array_keys($payload);
        $expected = array_keys($contract);
        sort($fields);
        sort($expected);
        if ($fields !== $expected) {
            throw new InvalidArgumentException('Event payload is unavailable.');
        }
        foreach ($contract as $field => $rule) {
            $value = $payload[$field];
            $valid = match (true) {
                $rule === 'uuidv7' => $this->isCanonicalIdentifier($value),
                $rule === 'uuidv7_list' => $this->isCanonicalIdentifierList($value),
                $rule === 'non_empty_string' => is_string($value) && $value !== '',
                is_array($rule) && is_string($value) => in_array($value, $rule, true),
                default => false,
            };
            if (! $valid) {
                throw new InvalidArgumentException('Event payload is unavailable.');
            }
        }
    }

    public function owner(string $event): string
    {
        return $this->owners[$event] ?? throw new InvalidArgumentException('Unregistered event.');
    }

    private function isCanonicalIdentifier(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }
        try {
            CanonicalIdentifier::fromString($value);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function isCanonicalIdentifierList(mixed $value): bool
    {
        if (! is_array($value) || $value === [] || ! array_is_list($value)) {
            return false;
        }

        $seen = [];
        foreach ($value as $identifier) {
            if (! is_string($identifier) || ! $this->isCanonicalIdentifier($identifier)) {
                return false;
            }
            if (isset($seen[$identifier])) {
                return false;
            }
            $seen[$identifier] = true;
        }

        return true;
    }
}
