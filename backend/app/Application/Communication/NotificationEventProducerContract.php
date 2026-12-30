<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * Source-owned authorization metadata for one executable event producer.
 * Runtime administrators cannot create these definitions through notification
 * configuration.
 */
final readonly class NotificationEventProducerContract
{
    /** @var list<string> */
    public array $contexts;

    /** @param array<array-key,mixed> $contexts */
    public function __construct(
        public string $producer,
        public string $source,
        array $contexts,
    ) {
        self::identifier($producer, 'Notification event producer');
        self::identifier($source, 'Notification event source');
        if (! array_is_list($contexts) || $contexts === []) {
            throw new InvalidArgumentException('Notification event producer contexts are unavailable.');
        }
        $normalized = [];
        foreach ($contexts as $context) {
            if (! is_string($context)) {
                throw new InvalidArgumentException('Notification event producer contexts are unavailable.');
            }
            self::identifier($context, 'Notification event producer context');
            $normalized[] = $context;
        }
        $normalized = array_values(array_unique($normalized));
        sort($normalized);
        $this->contexts = $normalized;
    }

    /** @return array{producer:string,source:string,contexts:list<string>} */
    public function toArray(): array
    {
        return ['producer' => $this->producer, 'source' => $this->source, 'contexts' => $this->contexts];
    }

    public function permits(NotificationEventDefinitionContract $event): bool
    {
        return $event->producer === $this->producer
            && $event->source === $this->source
            && array_diff($event->contexts, $this->contexts) === [];
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
