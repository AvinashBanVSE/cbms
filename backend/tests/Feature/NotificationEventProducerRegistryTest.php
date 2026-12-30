<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationEventDefinitionContract;
use App\Application\Communication\NotificationEventProducerContract;
use App\Application\Communication\NotificationEventProducerRegistry;
use App\Application\Security\SecurityNotificationEventCatalog;
use App\Application\Support\SupportNotificationEventCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotificationEventProducerRegistryTest extends TestCase
{
    public function test_built_in_producers_authorize_exact_source_and_context(): void
    {
        $registry = NotificationEventProducerRegistry::builtIn();
        $event = $this->event('security.session', 'security', ['security.session']);

        $registry->assertCanProduce($event);
        self::assertTrue($registry->has('security.session'));
        self::assertFalse($registry->has('security.unknown'));
    }

    public function test_unregistered_or_mismatched_producer_is_rejected(): void
    {
        $registry = NotificationEventProducerRegistry::builtIn();
        foreach ([
            $this->event('security.unknown', 'security', ['security.session']),
            $this->event('security.session', 'support', ['security.session']),
            $this->event('security.session', 'security', ['security.account']),
        ] as $event) {
            try {
                $registry->assertCanProduce($event);
                self::fail('An unregistered or out-of-scope producer was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification event producer is unregistered or out of scope.', $exception->getMessage());
            }
        }
    }

    public function test_producer_registration_is_idempotent_and_rejects_conflicting_identity(): void
    {
        $registry = new NotificationEventProducerRegistry;
        $producer = new NotificationEventProducerContract('example.producer', 'example', ['example.context']);
        $registry->register($producer);
        $registry->register($producer);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification event producer conflicts with its stable identity.');
        $registry->register(new NotificationEventProducerContract(
            'example.producer', 'different', ['example.context'],
        ));
    }

    public function test_source_owned_security_and_support_catalogues_use_registered_producers(): void
    {
        $registry = NotificationEventProducerRegistry::builtIn();
        $definitions = [
            ...SecurityNotificationEventCatalog::definitions(),
            ...SupportNotificationEventCatalog::definitions(),
        ];

        foreach ($definitions as $definition) {
            $registry->assertCanProduce($definition['contract']);
        }

        self::assertCount(27, $definitions);
    }

    /** @param list<string> $contexts */
    private function event(string $producer, string $source, array $contexts): NotificationEventDefinitionContract
    {
        return new NotificationEventDefinitionContract(
            $source,
            $producer,
            $contexts,
            [
                'reference' => [
                    'type' => 'reference', 'classification' => 'sensitive', 'source' => $source,
                    'allowed_purposes' => ['security'], 'required' => true,
                ],
            ],
            [],
            [],
            [],
            [],
            ['security'],
            'sensitive',
        );
    }
}
