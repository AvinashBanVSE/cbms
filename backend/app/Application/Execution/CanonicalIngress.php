<?php

declare(strict_types=1);

namespace App\Application\Execution;

use InvalidArgumentException;

/** Exact verified edge/registry binding. A host does not select an account or grant authority. */
final readonly class CanonicalIngress
{
    private function __construct(
        public string $host,
        public string $kind,
        public int $generation,
    ) {}

    /**
     * Only a qualified edge/registry adapter may call this after TLS, trusted proxy,
     * exact active mapping and generation verification. Never pass request headers as the registered host.
     */
    public static function fromVerifiedMapping(string $host, string $registeredHost, string $kind, int $generation): self
    {
        if ($host !== $registeredHost || strlen($host) > 253
            || preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/D', $host) !== 1
            || in_array($kind, ['platform', 'provider', 'organization'], true) === false
            || $generation < 1) {
            throw new InvalidArgumentException('Invalid canonical ingress.');
        }

        return new self($host, $kind, $generation);
    }
}
