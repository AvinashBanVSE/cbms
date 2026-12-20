<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Development-owned adapter catalogue; registration neither configures nor qualifies a provider. */
final class ProviderAdapterRegistry
{
    /** @var array<string,ProviderAdapterDefinition> */
    private array $definitions = [];

    public function register(ProviderAdapterDefinition $definition): void
    {
        $key = $this->key($definition->identity, $definition->version);
        if (isset($this->definitions[$key])) {
            throw new InvalidArgumentException('Duplicate provider adapter definition.');
        }
        $this->definitions[$key] = $definition;
    }

    public function get(string $identity, int $version): ProviderAdapterDefinition
    {
        if ($version < 1) {
            throw new InvalidArgumentException('Unregistered provider adapter definition.');
        }

        return $this->definitions[$this->key($identity, $version)]
            ?? throw new InvalidArgumentException('Unregistered provider adapter definition.');
    }

    /** Resolve only an explicitly registered channel/capability pair; this does not establish live qualification. */
    public function requireCapability(string $identity, int $version, ProviderChannel $channel, ProviderAdapterCapability $capability): ProviderAdapterDefinition
    {
        $definition = $this->get($identity, $version);
        if (! $definition->supports($channel, $capability)) {
            throw new InvalidArgumentException('Unregistered provider adapter capability.');
        }

        return $definition;
    }

    /** Resolve a code-registered Email implementation; this does not authorize or qualify a send. */
    public function requireEmailAdapter(string $identity, int $version): ProviderEmailAdapter
    {
        $definition = $this->requireCapability($identity, $version, ProviderChannel::Email, ProviderAdapterCapability::Dispatch);

        return $definition->emailAdapter
            ?? throw new InvalidArgumentException('Registered Email provider implementation is unavailable.');
    }

    /** Resolve a registered read-only Email evidence inquiry implementation. */
    public function requireEmailEvidenceAdapter(string $identity, int $version): ProviderEmailEvidenceAdapter
    {
        $definition = $this->requireCapability($identity, $version, ProviderChannel::Email, ProviderAdapterCapability::StatusInquiry);

        return $definition->emailEvidenceAdapter
            ?? throw new InvalidArgumentException('Registered Email evidence inquiry implementation is unavailable.');
    }

    /** Resolve only a code-registered probe; capability metadata alone never qualifies a provider. */
    public function qualificationProbe(string $identity, int $version, ProviderChannel $channel): ChannelQualificationProbe
    {
        $definition = $this->get($identity, $version);
        if ($definition->qualificationProbe === null || ! $definition->supports($channel, ProviderAdapterCapability::Dispatch)) {
            throw new InvalidArgumentException('Registered channel qualification probe is unavailable.');
        }

        return $definition->qualificationProbe;
    }

    /** Resolve only a code-owned probe for exact provider-configuration evidence. */
    public function providerConfigurationQualificationProbe(string $identity, int $version): ProviderConfigurationQualificationProbe
    {
        return $this->get($identity, $version)->configurationQualificationProbe
            ?? throw new InvalidArgumentException('Registered provider configuration qualification probe is unavailable.');
    }

    private function key(string $identity, int $version): string
    {
        return $identity.'@'.$version;
    }
}
