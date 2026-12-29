<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationEventDefinitionContract;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotificationEventContractBoundaryTest extends TestCase
{
    public function test_event_contract_round_trips_canonical_metadata_and_validates_occurrences(): void
    {
        $event = $this->event();
        $payload = [
            'owner_id' => '019bd7bd-0000-7000-8000-000000000001',
            'account_name' => 'Example account',
        ];

        $event->validateOccurrence('account.security', ['type' => 'main', 'reference' => 'portal-1'], $payload);
        $event->validateConditionFacts('account.security', ['owner_id' => $payload['owner_id']]);
        $event->validateRecipientCapability('designated_administrator', 'account.security');

        $restored = NotificationEventDefinitionContract::fromArray($event->toArray());
        self::assertSame($event->toArray(), $restored->toArray());
        self::assertSame($event->canonicalJson(), $restored->canonicalJson());
    }

    public function test_event_contract_rejects_invalid_occurrence_context_payload_and_facts(): void
    {
        $event = $this->event();
        $invalid = [
            function () use ($event): void {
                $event->validateOccurrence('wrong-purpose', ['type' => 'main', 'reference' => 'portal-1'], []);
            },
            function () use ($event): void {
                $event->validateOccurrence('account.security', ['type' => 'wrong', 'reference' => 'portal-1'], []);
            },
            function () use ($event): void {
                $event->validateOccurrence('account.security', ['type' => 'main', 'reference' => 'portal-1'], []);
            },
            function () use ($event): void {
                $event->validateOccurrence('account.security', ['type' => 'main', 'reference' => 'portal-1'], [
                    'owner_id' => 42,
                ]);
            },
            function () use ($event): void {
                $event->validateOccurrence('account.security', ['type' => 'main', 'reference' => 'portal-1'], [
                    'owner_id' => '019bd7bd-0000-7000-8000-000000000001', 'token' => 'never',
                ]);
            },
            function () use ($event): void {
                $event->validateConditionFacts('account.security', ['unknown' => 'value']);
            },
            function () use ($event): void {
                $event->validateConditionFacts('account.security', ['token' => 'never']);
            },
        ];

        foreach ($invalid as $attempt) {
            try {
                $attempt();
                self::fail('Invalid notification event data was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_event_capability_inventory_and_registered_references_are_exact(): void
    {
        $event = $this->event();

        try {
            $event->validateRecipientCapability('unknown_capability', 'account.security');
            self::fail('An unregistered recipient capability was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy references an unregistered event capability.', $exception->getMessage());
        }

        try {
            $event->validateRecipientCapability('designated_administrator', 'account.recovery');
            self::fail('A capability for another purpose was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy recipient capability is not applicable.', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        NotificationEventDefinitionContract::fromArray([
            ...$event->toArray(),
            'recipient_capability_inventory' => ['unregistered' => []],
        ]);
    }

    private function event(): NotificationEventDefinitionContract
    {
        return new NotificationEventDefinitionContract(
            'accounts',
            'accounts.owner',
            ['main'],
            [
                'owner_id' => [
                    'type' => 'uuid', 'classification' => 'sensitive', 'source' => 'accounts',
                    'allowed_purposes' => ['account.security'], 'required' => true,
                ],
                'account_name' => [
                    'type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                    'allowed_purposes' => ['account.security'], 'required' => false,
                ],
            ],
            ['owner_id', 'account_name'],
            ['designated_administrator'],
            ['account_name'],
            ['security-notification'],
            ['account.security'],
            'sensitive',
            [
                'designated_administrator' => [
                    'selector_family' => 'designated_administrator', 'context' => 'main',
                    'purpose' => 'account.security', 'eligibility' => 'active owner',
                    'data_access' => 'current verified destination', 'event_time_basis' => 'event',
                ],
            ],
        );
    }
}
