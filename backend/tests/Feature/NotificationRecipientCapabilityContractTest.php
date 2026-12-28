<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationEventDefinitionContract;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotificationRecipientCapabilityContractTest extends TestCase
{
    public function test_inventory_binds_selector_family_context_purpose_and_data_access(): void
    {
        $event = new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
            'subject' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], [],
            ['designated_administrator'], [], [], ['account.security'], 'sensitive', [
                'designated_administrator' => [
                    'selector_family' => 'designated_administrator', 'context' => 'main',
                    'purpose' => 'account.security', 'eligibility' => 'current_authorization',
                    'data_access' => 'owner_contact', 'event_time_basis' => 'current_authorized',
                ],
            ]);

        $event->validateRecipientCapability('designated_administrator', 'account.security');
        self::assertSame('current_authorized', $event->recipientCapabilityInventory['designated_administrator']['event_time_basis']);
    }

    public function test_inventory_rejects_unknown_capability_and_unsupported_selector_family(): void
    {
        try {
            new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
                'subject' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                    'allowed_purposes' => ['account.security'], 'required' => false],
            ], [],
                ['designated_administrator'], [], [], ['account.security'], 'sensitive', [
                    'other_capability' => [
                        'selector_family' => 'role', 'context' => 'main', 'purpose' => 'account.security',
                        'eligibility' => 'current_authorization', 'data_access' => 'owner_contact',
                        'event_time_basis' => 'event',
                    ],
                ]);
            self::fail('An inventory capability not registered by the event was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event recipient capability inventory is unavailable.', $exception->getMessage());
        }

        try {
            new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
                'subject' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                    'allowed_purposes' => ['account.security'], 'required' => false],
            ], [],
                ['designated_administrator'], [], [], ['account.security'], 'sensitive', [
                    'designated_administrator' => [
                        'selector_family' => 'arbitrary_query', 'context' => 'main', 'purpose' => 'account.security',
                        'eligibility' => 'current_authorization', 'data_access' => 'owner_contact',
                        'event_time_basis' => 'event',
                    ],
                ]);
            self::fail('An unsupported selector family was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification recipient capability contract is unavailable.', $exception->getMessage());
        }
    }

    public function test_inventory_purpose_mismatch_cannot_be_used_by_a_policy(): void
    {
        $event = new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
            'subject' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], [],
            ['designated_administrator'], [], [], ['account.security'], 'sensitive', [
                'designated_administrator' => [
                    'selector_family' => 'designated_administrator', 'context' => 'main',
                    'purpose' => 'owner.notice', 'eligibility' => 'current_authorization',
                    'data_access' => 'owner_contact', 'event_time_basis' => 'event',
                ],
            ]);
        try {
            $event->validateRecipientCapability('designated_administrator', 'account.security');
            self::fail('A capability for another purpose was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy recipient capability is not applicable.', $exception->getMessage());
        }
    }
}
