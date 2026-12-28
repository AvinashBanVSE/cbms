<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Security\SecurityNotificationEventRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SecurityNotificationEventRegistryTest extends TestCase implements AuthorityChangeGuard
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

    public function test_security_registry_registers_idempotent_draft_contracts(): void
    {
        $actor = CanonicalIdentifier::generate();
        $registry = new SecurityNotificationEventRegistry();
        $catalogue = new NotificationEventCatalogueStore($this);

        $first = $registry->registerDrafts($catalogue, $actor, 'register security event contracts');
        $second = $registry->registerDrafts($catalogue, $actor, 'repeat security event contracts');

        self::assertCount(11, $first);
        self::assertSame($first, $second);
        self::assertSame(11, DB::table('communication_event_definitions')->count());
        self::assertSame(11, DB::table('communication_event_definition_history')->count());
        self::assertSame(['draft'], DB::table('communication_event_definitions')->select('state')->distinct()->pluck('state')->all());
        self::assertSame(11, count(array_filter($this->operations,
            static fn (string $operation): bool => $operation === 'notification_event_definitions.register')));
    }
}
