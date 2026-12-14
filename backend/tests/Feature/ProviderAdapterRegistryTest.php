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
            ['email' => [ProviderAdapterCapability::Dispatch]]);
        $registry->register($definition);

        self::assertSame($definition, $registry->get('adapter.fixture', 1));
        self::assertSame([
            'identity' => 'adapter.fixture',
            'version' => 1,
            'channel_capabilities' => ['email' => ['dispatch']],
        ], $definition->snapshot());

        $this->expectException(InvalidArgumentException::class);
        $registry->get('adapter.fixture', 2);
    }

    public function test_duplicate_adapter_versions_cannot_change_registered_semantics(): void
    {
        $registry = new ProviderAdapterRegistry;
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 1,
            ['email' => [ProviderAdapterCapability::Dispatch]]));

        $this->expectException(InvalidArgumentException::class);
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 1,
            ['sms' => [ProviderAdapterCapability::Dispatch]]));
    }

    public function test_capabilities_cannot_be_inferred_across_channels_or_versions(): void
    {
        $registry = new ProviderAdapterRegistry;
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 1, [
            'email' => [ProviderAdapterCapability::Dispatch, ProviderAdapterCapability::DeliveryEvidence],
            'sms' => [ProviderAdapterCapability::Dispatch],
        ]));
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 2, [
            'sms' => [ProviderAdapterCapability::StatusInquiry],
        ]));
        $first = $registry->get('adapter.fixture', 1);
        self::assertTrue($first->supports(ProviderChannel::Email, ProviderAdapterCapability::DeliveryEvidence));
        self::assertTrue($first->supports(ProviderChannel::Sms, ProviderAdapterCapability::Dispatch));
        self::assertFalse($first->supports(ProviderChannel::Sms, ProviderAdapterCapability::DeliveryEvidence));
        self::assertFalse($first->supports(ProviderChannel::WhatsApp, ProviderAdapterCapability::Dispatch));
        self::assertFalse($first->supports(ProviderChannel::Sms, ProviderAdapterCapability::StatusInquiry));
        self::assertTrue($registry->get('adapter.fixture', 2)->supports(ProviderChannel::Sms, ProviderAdapterCapability::StatusInquiry));
        self::assertFalse($registry->get('adapter.fixture', 2)->supports(ProviderChannel::Sms, ProviderAdapterCapability::Dispatch));
    }

    public function test_registry_rejects_unsupported_channel_capability_without_using_another_version(): void
    {
        $registry = new ProviderAdapterRegistry;
        $definition = new ProviderAdapterDefinition('adapter.fixture', 1, ['sms' => [ProviderAdapterCapability::Dispatch]]);
        $registry->register($definition);
        $registry->register(new ProviderAdapterDefinition('adapter.fixture', 2, ['sms' => [ProviderAdapterCapability::DeliveryEvidence]]));
        self::assertSame($definition, $registry->requireCapability('adapter.fixture', 1, ProviderChannel::Sms, ProviderAdapterCapability::Dispatch));

        $this->expectException(InvalidArgumentException::class);
        $registry->requireCapability('adapter.fixture', 1, ProviderChannel::Sms, ProviderAdapterCapability::DeliveryEvidence);
    }

    public function test_adapter_definition_rejects_invalid_channel_capability_contracts(): void
    {
        foreach ([
            [],
            ['unknown' => [ProviderAdapterCapability::Dispatch]],
            ['in_app' => [ProviderAdapterCapability::Dispatch]],
            [[ProviderAdapterCapability::Dispatch]],
            ['email' => []],
            ['email' => 'dispatch'],
            ['email' => ['dispatch']],
            ['email' => ['named' => ProviderAdapterCapability::Dispatch]],
            ['email' => [ProviderAdapterCapability::Dispatch, ProviderAdapterCapability::Dispatch]],
        ] as $capabilities) {
            try {
                new ProviderAdapterDefinition('adapter.fixture', 1, $capabilities);
                self::fail('Invalid channel capability registration was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
