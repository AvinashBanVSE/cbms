<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * In-process source registry for executable notification event producers.
 * It is intentionally separate from the event catalogue and does not activate
 * an event, policy, route or provider.
 */
final class NotificationEventProducerRegistry
{
    /** @var array<string,NotificationEventProducerContract> */
    private array $producers = [];

    public function register(NotificationEventProducerContract $producer): void
    {
        $existing = $this->producers[$producer->producer] ?? null;
        if ($existing !== null && $existing->toArray() !== $producer->toArray()) {
            throw new InvalidArgumentException('Notification event producer conflicts with its stable identity.');
        }
        $this->producers[$producer->producer] = $producer;
    }

    public function assertCanProduce(NotificationEventDefinitionContract $event): void
    {
        $producer = $this->producers[$event->producer] ?? null;
        if ($producer === null || ! $producer->permits($event)) {
            throw new InvalidArgumentException('Notification event producer is unregistered or out of scope.');
        }
    }

    public function has(string $producer): bool
    {
        return isset($this->producers[$producer]);
    }

    /**
     * The source-owned security and support catalogues are the only built-in
     * producers currently declared by this candidate. This list is not a
     * runtime administrator extension point.
     */
    public static function builtIn(): self
    {
        $registry = new self;
        $registry->register(new NotificationEventProducerContract(
            'security.session', 'security', ['security.session'],
        ));
        $registry->register(new NotificationEventProducerContract(
            'security.credential', 'security', ['security.account'],
        ));
        $registry->register(new NotificationEventProducerContract(
            'security.recovery', 'security', ['security.account'],
        ));
        $registry->register(new NotificationEventProducerContract(
            'support.ticket', 'support', ['support.ticket', 'support.major_incident'],
        ));

        return $registry;
    }
}
