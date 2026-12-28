<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDigestCollectionState;
use App\Application\Communication\NotificationDigestLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationDigestLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_digest_collection_is_idempotent_deduplicated_and_terminally_closed(): void
    {
        $ledger = new NotificationDigestLedger();
        $collection = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $event = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $collection, $occurrence, $policy, $event, $actor): void {
            $start = CarbonImmutable::now()->subHour();
            $end = CarbonImmutable::now()->addHour();
            $ledger->openCollection($collection, $occurrence, $policy, 'recipient-reference', $start, $end,
                'digest-key-1', $actor, 'open digest collection');
            $ledger->openCollection($collection, $occurrence, $policy, 'recipient-reference', $start, $end,
                'digest-key-1', $actor, 'replay digest collection');
            $ledger->addItem($collection, $event, 'item-reference-1', 'membership-key-1', $actor,
                'add digest item');
            $ledger->addItem($collection, $event, 'item-reference-1', 'membership-key-1', $actor,
                'replay digest item');
            self::assertSame(2, $ledger->closeCollection($collection, 1, $actor,
                'close digest collection'));
            self::assertSame(NotificationDigestCollectionState::Closed->value,
                DB::table('communication_notification_digest_collections')->where('id', $collection->value)
                    ->value('state'));
            self::assertSame(1, DB::table('communication_notification_digest_items')
                ->where('collection_id', $collection->value)->count());
        });
    }

    public function test_digest_items_cannot_be_added_after_terminal_close(): void
    {
        $ledger = new NotificationDigestLedger();
        $collection = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $collection, $actor): void {
            $ledger->openCollection($collection, CanonicalIdentifier::generate(), CanonicalIdentifier::generate(),
                'recipient-reference', CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(),
                'digest-key-2', $actor, 'open second digest');
            $ledger->closeCollection($collection, 1, $actor, 'close second digest');
            $ledger->addItem($collection, CanonicalIdentifier::generate(), 'late-item', 'late-membership', $actor,
                'late digest item');
        });
    }
}
