<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Immutable code-owned description of an adapter; it contains no endpoint or tenant secret. */
final readonly class ProviderAdapterDefinition
{
    /** @var non-empty-array<string,non-empty-list<ProviderAdapterCapability>> */
    public array $channelCapabilities;

    /** @param array<array-key,mixed> $channelCapabilities Exact capabilities for each supported provider-backed channel. */
    public function __construct(
        public string $identity,
        public int $version,
        array $channelCapabilities,
        public ?ChannelQualificationProbe $qualificationProbe = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $identity) !== 1 || $version < 1
            || $channelCapabilities === []) {
            throw new InvalidArgumentException('Invalid provider adapter definition.');
        }
        foreach ($channelCapabilities as $channel => $capabilities) {
            if (! is_string($channel) || ProviderChannel::tryFrom($channel) === null
                || ! is_array($capabilities) || ! array_is_list($capabilities) || $capabilities === []) {
                throw new InvalidArgumentException('Invalid provider adapter definition.');
            }
            foreach ($capabilities as $capability) {
                if (! $capability instanceof ProviderAdapterCapability) {
                    throw new InvalidArgumentException('Invalid provider adapter definition.');
                }
            }
            if (count(array_unique($capabilities, SORT_REGULAR)) !== count($capabilities)) {
                throw new InvalidArgumentException('Invalid provider adapter definition.');
            }
        }
        /** @var non-empty-array<string,non-empty-list<ProviderAdapterCapability>> $channelCapabilities */
        $this->channelCapabilities = $channelCapabilities;
    }

    public function supports(ProviderChannel $channel, ProviderAdapterCapability $capability): bool
    {
        return in_array($capability, $this->channelCapabilities[$channel->value] ?? [], true);
    }

    /** @return array{identity: string, version: int, channel_capabilities: array<string,list<string>>} */
    public function snapshot(): array
    {
        $capabilities = [];
        foreach ($this->channelCapabilities as $channel => $registered) {
            $capabilities[$channel] = array_map(static fn (ProviderAdapterCapability $capability): string => $capability->value, $registered);
        }

        return ['identity' => $this->identity, 'version' => $this->version, 'channel_capabilities' => $capabilities];
    }
}
