<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProviderAdapterRegistryTest extends TestCase
{
    public function test_only_development_registered_adapter_capabilities_can_be_resolved(): void
    {
        $registry = new ProviderAdapterRegistry;
        $definition = new ProviderAdapterDefinition('adapter.fixture', 1,
            [ProviderChannel::Email], [ProviderAdapterCapability::Dispatch]);
        $registry->register($definition);

        self::assertSame($definition, $registry->get('adapter.fixture', 1));
        self::assertSame([
            'identity' => 'adapter.fixture',
            'version' => 1,
            'channels' => ['email'],
            'capabilities' => ['dispatch'],
        ], $definition->snapshot());

        $this->expectException(InvalidArgumentException::class);
        $registry->get('adapter.fixture', 2);
    }

    public function test_duplicate_adapter_versions_cannot_change_registered_semantics(): void
    {
        $registry = new ProviderAdapterRegistry;
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 1,
            [ProviderChannel::Email], [ProviderAdapterCapability::Dispatch]));

        $this->expectException(InvalidArgumentException::class);
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 1,
            [ProviderChannel::Sms], [ProviderAdapterCapability::Dispatch]));
    }

    public function test_adapter_definition_rejects_untyped_or_duplicate_channels(): void
    {
        try {
            new ProviderAdapterDefinition('adapter.fixture', 1, ['email'], [ProviderAdapterCapability::Dispatch]);
            self::fail('Untyped channel capability was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        new ProviderAdapterDefinition('adapter.fixture', 1,
            [ProviderChannel::Email, ProviderChannel::Email], [ProviderAdapterCapability::Dispatch]);
    }

    public function test_adapter_definition_requires_nonempty_unique_typed_capabilities(): void
    {
        try {
            new ProviderAdapterDefinition('adapter.fixture', 1, [ProviderChannel::Email], []);
            self::fail('An adapter with no declared capabilities was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        new ProviderAdapterDefinition('adapter.fixture', 1, [ProviderChannel::Email], [
            ProviderAdapterCapability::Dispatch,
            ProviderAdapterCapability::Dispatch,
        ]);
    }
}
