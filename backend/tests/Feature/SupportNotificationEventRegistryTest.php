<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Support\SupportNotificationEventRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportNotificationEventRegistryTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_support_registry_registers_the_complete_catalog_as_draft_and_is_idempotent(): void
    {
        $actor = CanonicalIdentifier::generate();
        $registry = new SupportNotificationEventRegistry;
        $catalogue = new NotificationEventCatalogueStore($this);

        $first = $registry->registerDrafts($catalogue, $actor, 'register support event contracts');
        $second = $registry->registerDrafts($catalogue, $actor, 'repeat support event contracts');

        self::assertCount(16, $first);
        self::assertSame($first, $second);
        self::assertSame(16, DB::table('communication_event_definitions')->count());
        self::assertSame(16, DB::table('communication_event_definition_history')->count());
        self::assertSame(['draft'], DB::table('communication_event_definitions')->select('state')->distinct()->pluck('state')->all());
        self::assertSame(16, count(array_filter($this->operations,
            static fn (string $operation): bool => $operation === 'notification_event_definitions.register')));
        $internalDefinitions = DB::table('communication_event_definitions')->whereIn('code', [
            'support.ticket.customer_reply', 'support.ticket.agent_reply',
            'support.ticket.escalation', 'support.ticket.request_decision',
        ])->get();
        foreach ($internalDefinitions as $definition) {
            if (! is_string($definition->definition ?? null)) {
                throw new InvalidArgumentException('Notification definition payload is unavailable.');
            }
            $contract = json_decode($definition->definition, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($contract)) {
                throw new InvalidArgumentException('Notification definition contract is unavailable.');
            }
            self::assertSame([], $contract['recipient_capabilities'] ?? null);
        }
    }
}
