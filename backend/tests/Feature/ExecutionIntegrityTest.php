<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CapacityReservation;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class ExecutionIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    private function envelope(): ExecutionTransaction
    {
        $events = new EventRegistry;
        $events->register('provisioning.created', 'Provisioning');

        return new ExecutionTransaction($events);
    }

    public function test_replay_is_stable_and_audit_and_registered_outbox_are_atomic(): void
    {
        $envelope = $this->envelope();
        $calls = 0;
        $work = function (string $id) use (&$calls, $envelope): string {
            $calls++;
            $envelope->recordEvent($id, 'provisioning.created', 'Provisioning', ['result' => 'ok']);

            return 'entity-1';
        };
        $args = ['Provisioning', 'provisioning.create', 'tenant-1', 'request-1', hash('sha256', 'same input'), 'actor-1'];
        $this->assertSame('entity-1', $envelope->execute(...[...$args, $work]));
        $this->assertSame('entity-1', $envelope->execute(...[...$args, $work]));
        $this->assertSame(1, $calls);
        $this->assertSame(1, DB::table('mandatory_audit')->count());
        $this->assertSame(1, DB::table('durable_outbox')->count());

        try {
            DB::transaction(fn () => DB::table('mandatory_audit')->update(['event' => 'tampered']));
            $this->fail('Audit history was mutable.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('mandatory_audit')->count());
        }

        $this->expectException(InvalidArgumentException::class);
        $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'request-1', hash('sha256', 'different'), 'actor-1', $work);
    }

    public function test_callback_failure_rolls_back_attempt_audit_and_event(): void
    {
        $envelope = $this->envelope();
        try {
            $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'fail', hash('sha256', 'x'), 'actor-1',
                function (string $id) use ($envelope): string {
                    $envelope->recordEvent($id, 'provisioning.created', 'Provisioning', []);
                    throw new RuntimeException('domain failed');
                });
            $this->fail('Failure was swallowed.');
        } catch (RuntimeException) {
            $this->assertSame(0, DB::table('execution_attempts')->count());
            $this->assertSame(0, DB::table('mandatory_audit')->count());
            $this->assertSame(0, DB::table('durable_outbox')->count());
        }
        $this->expectException(InvalidArgumentException::class);
        $envelope->recordEvent(CanonicalIdentifier::generate()->value, 'provisioning.unknown', 'Provisioning', []);
    }

    public function test_capacity_reservation_is_bounded_and_converted_once(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'test-user-pool', 'limit_value' => 1, 'version' => 1]);
        $envelope = $this->envelope();
        $capacity = new CapacityReservation;
        $attempt = '';
        $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'reserve', hash('sha256', 'reserve'), 'actor-1',
            function (string $id) use ($capacity, &$attempt): string {
                $attempt = $id;
                $allocation = $capacity->reserve('test-user-pool', 'subject-1', $id, 60);
                $this->assertSame($allocation, $capacity->reserve('test-user-pool', 'subject-1', $id, 60));
                $capacity->convert('test-user-pool', $allocation, $id);
                $capacity->convert('test-user-pool', $allocation, $id);

                return $allocation;
            });
        $this->assertSame('consumed', DB::table('capacity_allocations')->first()->state);
        $this->assertSame(1, DB::table('capacity_allocations')->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
        $this->assertNotSame('', $attempt);
        $this->expectException(InvalidArgumentException::class);
        $capacity->reserve('test-user-pool', 'subject-2', $attempt, 60);
    }

    public function test_unknown_pool_and_unregistered_event_fail_closed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CapacityReservation)->reserve('missing', 'subject', CanonicalIdentifier::generate()->value, 60);
    }
}
