<?php

declare(strict_types=1);

namespace App\Application\Execution;

use InvalidArgumentException;

/** Event identities are development registered; durable capture and dispatch follow at GF-01C. */
final class EventRegistry
{
    /** @var array<string, string> */
    private array $owners = [];

    public function register(string $event, string $owner): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $event) !== 1 || $owner === '' || isset($this->owners[$event])) {
            throw new InvalidArgumentException('Invalid event registration.');
        }
        $this->owners[$event] = $owner;
    }

    public function owner(string $event): string
    {
        return $this->owners[$event] ?? throw new InvalidArgumentException('Unregistered event.');
    }
}
