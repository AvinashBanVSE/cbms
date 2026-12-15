<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Provider-neutral Draft contract with only registered capabilities and logical references. */
final readonly class ChannelContractDefinition
{
    /** @param list<ProviderAdapterCapability> $capabilities */
    private function __construct(
        public string $adapterIdentity,
        public int $adapterVersion,
        public array $capabilities,
        public string $destination,
        public string $content,
    ) {}

    /** @param array<string,mixed> $contract */
    public static function fromArray(
        ProviderChannel $channel,
        array $contract,
        ProviderAdapterRegistry $adapters,
    ): self {
        $allowed = ['adapter_identity', 'adapter_version', 'capabilities', 'destination', 'content'];
        if (array_diff(array_keys($contract), $allowed) !== [] || array_diff($allowed, array_keys($contract)) !== []) {
            throw new InvalidArgumentException('Invalid channel contract.');
        }

        $identity = $contract['adapter_identity'] ?? null;
        $version = $contract['adapter_version'] ?? null;
        $capabilities = $contract['capabilities'] ?? null;
        $destination = $contract['destination'] ?? null;
        $content = $contract['content'] ?? null;
        if (! is_string($identity) || ! is_int($version) || ! is_array($capabilities)
            || ! array_is_list($capabilities) || $capabilities === []
            || ! is_string($destination) || ! is_string($content)
            || preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $destination) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $content) !== 1) {
            throw new InvalidArgumentException('Invalid channel contract.');
        }

        $resolved = [];
        foreach ($capabilities as $capability) {
            if (! is_string($capability) || ($resolvedCapability = ProviderAdapterCapability::tryFrom($capability)) === null
                || in_array($resolvedCapability, $resolved, true)) {
                throw new InvalidArgumentException('Invalid channel contract capability.');
            }
            $adapters->requireCapability($identity, $version, $channel, $resolvedCapability);
            $resolved[] = $resolvedCapability;
        }

        return new self($identity, $version, $resolved, $destination, $content);
    }

    /** @return array{adapter_identity: string, adapter_version: int, capabilities: list<string>, destination: string, content: string} */
    public function toArray(): array
    {
        return [
            'adapter_identity' => $this->adapterIdentity,
            'adapter_version' => $this->adapterVersion,
            'capabilities' => array_map(static fn (ProviderAdapterCapability $capability): string => $capability->value, $this->capabilities),
            'destination' => $this->destination,
            'content' => $this->content,
        ];
    }
}
