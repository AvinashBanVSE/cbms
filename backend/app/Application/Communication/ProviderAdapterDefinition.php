<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Immutable code-owned description of an adapter; it contains no endpoint or tenant secret. */
final readonly class ProviderAdapterDefinition
{
    /**
     * @param non-empty-list<ProviderChannel> $channels
     * @param non-empty-list<ProviderAdapterCapability> $capabilities
     */
    public function __construct(
        public string $identity,
        public int $version,
        public array $channels,
        public array $capabilities,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $identity) !== 1 || $version < 1
            || ! array_is_list($channels) || ! array_is_list($capabilities)
            || $channels === [] || $capabilities === []
            || count(array_unique($channels, SORT_REGULAR)) !== count($channels)
            || count(array_unique($capabilities, SORT_REGULAR)) !== count($capabilities)) {
            throw new InvalidArgumentException('Invalid provider adapter definition.');
        }

        foreach ($channels as $channel) {
            if (! $channel instanceof ProviderChannel) {
                throw new InvalidArgumentException('Invalid provider adapter definition.');
            }
        }
        foreach ($capabilities as $capability) {
            if (! $capability instanceof ProviderAdapterCapability) {
                throw new InvalidArgumentException('Invalid provider adapter definition.');
            }
        }
    }

    /** @return array{identity: string, version: int, channels: list<string>, capabilities: list<string>} */
    public function snapshot(): array
    {
        return [
            'identity' => $this->identity,
            'version' => $this->version,
            'channels' => array_map(static fn (ProviderChannel $channel): string => $channel->value, $this->channels),
            'capabilities' => array_map(static fn (ProviderAdapterCapability $capability): string => $capability->value, $this->capabilities),
        ];
    }
}
