<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\CapacityReservation;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionObservation;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\InitializationSynchronization;
use App\Application\Execution\OutboxDelivery;
use App\Application\Security\SecurityEventContracts;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class ExecutionIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, int> */
    private array $initialCounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Independent PostgreSQL races preserve committed synthetic evidence.
        foreach (['execution_attempts', 'mandatory_audit', 'durable_outbox'] as $table) {
            $this->initialCounts[$table] = DB::table($table)->count();
        }
    }

    public function test_production_event_registry_is_shared_and_contains_registered_security_event(): void
    {
        $events = app(EventRegistry::class);

        self::assertSame($events, app(EventRegistry::class));
        foreach ([SecurityEventContracts::LOGIN_SUCCEEDED, SecurityEventContracts::TOKEN_REPLAY, SecurityEventContracts::SESSION_REVOKED,
            SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL, SecurityEventContracts::RECOVERY_INITIATED,
            SecurityEventContracts::RECOVERY_COMPLETED, SecurityEventContracts::PASSWORD_CHANGED,
            SecurityEventContracts::AUTHENTICATOR_CHANGED] as $event) {
            self::assertSame('security', $events->owner($event));
        }
    }

    public function test_registered_security_events_reject_payload_drift_before_outbox_commit(): void
    {
        $events = app(EventRegistry::class);
        $execution = new ExecutionTransaction($events);
        $account = CanonicalIdentifier::generate()->value;
        $session = CanonicalIdentifier::generate()->value;
        $invalidPayloads = [
            ['account' => $account, 'session' => $session, 'operation' => 'unregistered.operation'],
            ['account' => 'not-a-canonical-identifier', 'session' => $session, 'operation' => 'sessions.revoke_other'],
            ['account' => $account, 'session' => $session, 'operation' => 'sessions.revoke_other', 'secret' => 'must-not-escape'],
        ];
        foreach ($invalidPayloads as $index => $payload) {
            try {
                $execution->execute('security', SecurityEventContracts::SESSION_REVOKED, 'fixture-context',
                    'invalid-payload-'.$index, hash('sha256', 'invalid-payload-'.$index), 'fixture-actor',
                    function (string $attempt) use ($execution, $account, $payload): string {
                        $execution->recordEvent($attempt, SecurityEventContracts::SESSION_REVOKED, 'security', $payload);

                        return $account;
                    });
                self::fail('Malformed registered security event payload was committed.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Event payload is unavailable.', $exception->getMessage());
            }
        }
        self::assertSame($this->initialCounts['execution_attempts'], DB::table('execution_attempts')->count());
        self::assertSame($this->initialCounts['durable_outbox'], DB::table('durable_outbox')->count());
        $events->assertPayload(SecurityEventContracts::RECOVERY_COMPLETED, [
            'account' => $account, 'flow' => $session, 'purpose' => 'admin-password',
        ]);
        $events->assertPayload(SecurityEventContracts::TOKEN_REPLAY, ['account' => $account, 'session' => $session]);
        $events->assertPayload(SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL, [
            'account' => $account, 'session' => $session, 'targets' => [$session],
        ]);
        $events->assertPayload(SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS, [
            'account' => $account, 'session' => $session, 'targets' => [$session],
        ]);
        $events->assertPayload(SecurityEventContracts::PASSWORD_CHANGED, [
            'account' => $account, 'flow' => $session, 'operation' => 'password_change',
        ]);
        $events->assertPayload(SecurityEventContracts::AUTHENTICATOR_CHANGED, [
            'account' => $account, 'flow' => $session, 'operation' => 'replaced',
        ]);
        foreach ([
            [SecurityEventContracts::PASSWORD_CHANGED, [
                'account' => $account, 'flow' => $session, 'operation' => 'password_change', 'password' => 'secret',
            ]],
            [SecurityEventContracts::AUTHENTICATOR_CHANGED, [
                'account' => $account, 'flow' => $session, 'operation' => 'unknown',
            ]],
        ] as [$event, $payload]) {
            try {
                $events->assertPayload($event, $payload);
                self::fail('A malformed credential security event payload was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Event payload is unavailable.', $exception->getMessage());
            }
        }
        try {
            $execution->execute('security', SecurityEventContracts::TOKEN_REPLAY, 'fixture-context',
                'replay-secret-in-payload', hash('sha256', 'replay-secret-in-payload'), 'fixture-actor',
                function (string $attempt) use ($execution, $account, $session): string {
                    $execution->recordEvent($attempt, SecurityEventContracts::TOKEN_REPLAY, 'security', [
                        'account' => $account, 'session' => $session, 'token' => 'must-not-escape',
                    ]);

                    return $session;
                });
            self::fail('A token replay event containing token material was committed.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event payload is unavailable.', $exception->getMessage());
        }
        self::assertSame($this->initialCounts['execution_attempts'], DB::table('execution_attempts')->count());
        self::assertSame($this->initialCounts['durable_outbox'], DB::table('durable_outbox')->count());
        try {
            $events->assertPayload(SecurityEventContracts::RECOVERY_INITIATED, [
                'account' => $account, 'flow' => $session, 'purpose' => 'ordinary.notification',
            ]);
            self::fail('An unregistered recovery purpose was accepted by the event contract.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event payload is unavailable.', $exception->getMessage());
        }
    }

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
        $replayChecks = 0;
        $this->assertSame('entity-1', $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'request-1',
            hash('sha256', 'same input'), 'actor-1', $work, onCommittedReplay: function () use (&$replayChecks): void {
                self::assertGreaterThan(0, DB::transactionLevel());
                $replayChecks++;
            }));
        $this->assertSame(1, $calls);
        $this->assertSame(1, $replayChecks);
        $this->assertSame($this->initialCounts['mandatory_audit'] + 1, DB::table('mandatory_audit')->count());
        $this->assertSame($this->initialCounts['durable_outbox'] + 1, DB::table('durable_outbox')->count());

        try {
            $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'request-1', hash('sha256', 'same input'), 'actor-1',
                $work, onCommittedReplay: static function (): void {
                    throw new InvalidArgumentException('Fresh replay proof rejected.');
                });
            self::fail('Committed replay bypassed its fresh proof check.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Fresh replay proof rejected.', $error->getMessage());
        }
        self::assertSame($this->initialCounts['mandatory_audit'] + 1, DB::table('mandatory_audit')->count());

        try {
            DB::transaction(fn () => DB::table('mandatory_audit')->update(['event' => 'tampered']));
            $this->fail('Audit history was mutable.');
        } catch (QueryException) {
            $this->assertSame($this->initialCounts['mandatory_audit'] + 1, DB::table('mandatory_audit')->count());
        }

        $this->expectException(InvalidArgumentException::class);
        $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'request-1', hash('sha256', 'different'), 'actor-1', $work);
    }

    public function test_committed_replay_requires_audit_for_the_exact_operation(): void
    {
        $attempt = CanonicalIdentifier::generate()->value;
        $context = 'tenant-exact-audit';
        $request = 'wrong-event-audit';
        $fingerprint = hash('sha256', 'same input');
        DB::table('execution_attempts')->insert([
            'id' => $attempt,
            'owner' => 'Provisioning',
            'operation' => 'provisioning.create',
            'context_key' => $context,
            'request_key' => $request,
            'fingerprint' => $fingerprint,
            'outcome_key' => 'entity-1',
            'status' => 'committed',
            'created_at' => now(),
            'completed_at' => now(),
        ]);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $attempt,
            'owner' => 'Provisioning',
            'event' => 'provisioning.create',
            'actor_key' => 'actor-1',
            'context_key' => $context,
            'facts' => json_encode((object) [], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $attempt,
            'owner' => 'Provisioning',
            'event' => 'provisioning.create',
            'actor_key' => 'actor-1',
            'context_key' => $context,
            'facts' => json_encode((object) [], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->envelope()->execute('Provisioning', 'provisioning.create', $context, $request, $fingerprint, 'actor-1',
            static fn (): string => 'must-not-run');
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
            $this->assertSame($this->initialCounts['execution_attempts'] + 0, DB::table('execution_attempts')->count());
            $this->assertSame($this->initialCounts['mandatory_audit'] + 0, DB::table('mandatory_audit')->count());
            $this->assertSame($this->initialCounts['durable_outbox'] + 0, DB::table('durable_outbox')->count());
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
            function (string $id) use ($capacity, $envelope, &$attempt): string {
                $attempt = $id;
                $allocation = $capacity->reserve('test-user-pool', 'subject-1', $id, 60);
                $this->assertSame($allocation, $capacity->reserve('test-user-pool', 'subject-1', $id, 60));
                $capacity->convert('test-user-pool', $allocation, $id);
                $capacity->convert('test-user-pool', $allocation, $id);
                try {
                    $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'capacity-full', hash('sha256', 'capacity-full'), 'actor-1',
                        fn (string $pending): string => $capacity->reserve('test-user-pool', 'subject-2', $pending, 60));
                    $this->fail('Full capacity was allocated to a second subject.');
                } catch (InvalidArgumentException $error) {
                    $this->assertSame('Capacity unavailable.', $error->getMessage());
                }

                return $allocation;
            });
        $this->assertSame('consumed', DB::table('capacity_allocations')->first()->state);
        $this->assertSame(1, DB::table('capacity_allocations')->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
        $this->assertNotSame('', $attempt);
    }

    public function test_independent_processes_cannot_oversubscribe_a_capacity_pool(): void
    {
        $database = config('database.connections.pgsql');
        $pool = 'capacity-race-'.bin2hex(random_bytes(8));
        $winnerAttempt = CanonicalIdentifier::generate()->value;
        $loserAttempt = CanonicalIdentifier::generate()->value;
        $contenderAttempt = CanonicalIdentifier::generate()->value;
        $barrier = sys_get_temp_dir().'/cbms-capacity-race-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($barrier, 0700));

        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::table('capacity_pools')->insert(['pool_key' => $pool, 'limit_value' => 1, 'version' => 1]);
        foreach ([$winnerAttempt, $loserAttempt, $contenderAttempt] as $attempt) {
            DB::table('execution_attempts')->insert([
                'id' => $attempt, 'owner' => 'Provisioning', 'operation' => 'provisioning.create',
                'context_key' => 'tenant-'.$pool, 'request_key' => $attempt,
                'fingerprint' => hash('sha256', $attempt), 'request_binding' => null,
                'status' => 'pending', 'created_at' => now(),
            ]);
        }

        $environment = static function (string $label, string $subject, string $attempt, bool $hold, string $action = 'reserve', string $allocation = '') use ($database, $pool, $barrier): array {
            return array_merge(getenv() ?: [], [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => (string) $database['host'],
                'DB_PORT' => (string) $database['port'], 'DB_DATABASE' => (string) $database['database'],
                'DB_USERNAME' => (string) $database['username'], 'DB_PASSWORD' => (string) $database['password'],
                'CBMS_TEST_DB_MODE' => 'fixture', 'CBMS_CAPACITY_POOL' => $pool,
                'CBMS_CAPACITY_SUBJECT' => $subject, 'CBMS_CAPACITY_ATTEMPT' => $attempt,
                'CBMS_CAPACITY_BARRIER' => $barrier, 'CBMS_CAPACITY_LABEL' => $label,
                'CBMS_CAPACITY_HOLD' => $hold ? '1' : '0', 'CBMS_CAPACITY_ACTION' => $action,
                'CBMS_CAPACITY_ALLOCATION' => $allocation,
            ]);
        };
        $start = static function (string $label, string $subject, string $attempt, bool $hold, string $action = 'reserve', string $allocation = '') use ($environment): array {
            $pipes = [];
            $process = proc_open([PHP_BINARY, __DIR__.'/../Support/capacity-reservation-concurrency-worker.php'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
                dirname(__DIR__, 2), $environment($label, $subject, $attempt, $hold, $action, $allocation));
            if (! is_resource($process)) {
                throw new RuntimeException('Independent capacity process failed to start.');
            }
            fclose($pipes[0]);

            return [$process, $pipes];
        };
        $finish = static function (array $worker): array {
            [$process, $pipes] = $worker;
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $status = proc_close($process);
            if ($status !== 0) {
                throw new RuntimeException('Independent capacity process failed with status '.$status.': '.trim((string) $error));
            }
            $result = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($result) || ! is_string($result['outcome'] ?? null)) {
                throw new RuntimeException('Independent capacity process returned invalid evidence.');
            }

            return $result;
        };
        $waitFor = static function (string $path): void {
            $deadline = microtime(true) + 15;
            while (! is_file($path)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Independent capacity process barrier timed out.');
                }
                usleep(10_000);
            }
        };
        $workers = [];
        try {
            $workers['winner'] = $start('winner', 'subject-winner', $winnerAttempt, true);
            $waitFor($barrier.'/ready-winner');
            $workers['loser'] = $start('loser', 'subject-loser', $loserAttempt, false);
            $waitFor($barrier.'/pid-loser');
            $deadline = microtime(true) + 10;
            do {
                $waiting = DB::table('pg_stat_activity')->where('application_name', 'cbms-capacity-loser')
                    ->where('wait_event_type', 'Lock')->exists();
                if (! $waiting && microtime(true) >= $deadline) {
                    throw new RuntimeException('Competing capacity process did not wait on the pool lock.');
                }
                if (! $waiting) {
                    usleep(10_000);
                }
            } while (! $waiting);

            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame('reserved', $finish($workers['winner'])['outcome']);
            self::assertSame('denied', $finish($workers['loser'])['outcome']);
            self::assertSame(1, DB::table('capacity_allocations')->where('pool_key', $pool)
                ->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
            self::assertDatabaseHas('capacity_allocations', ['pool_key' => $pool, 'subject_key' => 'subject-winner',
                'attempt_id' => $winnerAttempt, 'state' => 'reserved']);
            self::assertDatabaseMissing('capacity_allocations', ['pool_key' => $pool, 'subject_key' => 'subject-loser']);
            $allocationId = (string) DB::table('capacity_allocations')->where('pool_key', $pool)->value('id');
            unlink($barrier.'/release');
            $workers['convert-first'] = $start('convert-first', 'subject-winner', $winnerAttempt, true, 'convert', $allocationId);
            $waitFor($barrier.'/ready-convert-first');
            $workers['convert-second'] = $start('convert-second', 'subject-winner', $winnerAttempt, false, 'convert', $allocationId);
            $waitFor($barrier.'/pid-convert-second');
            $deadline = microtime(true) + 10;
            do {
                $waiting = DB::table('pg_stat_activity')->where('application_name', 'cbms-capacity-convert-second')
                    ->where('wait_event_type', 'Lock')->exists();
                if (! $waiting && microtime(true) >= $deadline) {
                    throw new RuntimeException('Competing conversion process did not wait on the execution lock.');
                }
                if (! $waiting) {
                    usleep(10_000);
                }
            } while (! $waiting);
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame('converted', $finish($workers['convert-first'])['outcome']);
            self::assertSame('converted', $finish($workers['convert-second'])['outcome']);
            self::assertSame(1, DB::table('capacity_allocations')->where('pool_key', $pool)
                ->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
            self::assertDatabaseHas('capacity_allocations', ['id' => $allocationId, 'state' => 'consumed']);

            DB::table('execution_attempts')->where('id', $winnerAttempt)->update(['status' => 'uncertain']);
            DB::table('capacity_allocations')->where('id', $allocationId)->update(['state' => 'uncertain']);
            unlink($barrier.'/release');
            $workers['release'] = $start('release', 'subject-winner', $winnerAttempt, true, 'release');
            $waitFor($barrier.'/ready-release');
            $workers['reserve-during-release'] = $start('reserve-during-release', 'subject-loser', $loserAttempt, false);
            self::assertSame('denied', $finish($workers['reserve-during-release'])['outcome']);
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame('released', $finish($workers['release'])['outcome']);
            $workers['reserve-after-release'] = $start('reserve-after-release', 'subject-loser', $loserAttempt, false);
            self::assertSame('reserved', $finish($workers['reserve-after-release'])['outcome']);
            self::assertDatabaseHas('capacity_allocations', ['id' => $allocationId, 'state' => 'released']);
            self::assertSame(1, DB::table('capacity_allocations')->where('pool_key', $pool)
                ->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());

            DB::table('execution_attempts')->where('id', $loserAttempt)->update(['status' => 'uncertain']);
            $reconciledAllocation = DB::table('capacity_allocations')->where('attempt_id', $loserAttempt)->value('id');
            self::assertIsString($reconciledAllocation);
            DB::table('capacity_allocations')->where('id', $reconciledAllocation)->update(['state' => 'uncertain']);
            unlink($barrier.'/release');
            $workers['commit'] = $start('commit', 'subject-loser', $loserAttempt, true, 'commit');
            $waitFor($barrier.'/ready-commit');
            $workers['reserve-during-commit'] = $start('reserve-during-commit', 'subject-contender', $contenderAttempt, false);
            self::assertSame('denied', $finish($workers['reserve-during-commit'])['outcome']);
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame('committed', $finish($workers['commit'])['outcome']);
            $workers['reserve-after-commit'] = $start('reserve-after-commit', 'subject-contender', $contenderAttempt, false);
            self::assertSame('denied', $finish($workers['reserve-after-commit'])['outcome']);
            self::assertDatabaseHas('capacity_allocations', ['id' => $reconciledAllocation, 'state' => 'consumed']);
            self::assertSame(1, DB::table('capacity_allocations')->where('pool_key', $pool)
                ->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
        } finally {
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            foreach ($workers as $worker) {
                if (is_resource($worker[0])) {
                    foreach ([1, 2] as $pipe) {
                        if (is_resource($worker[1][$pipe])) {
                            fclose($worker[1][$pipe]);
                        }
                    }
                    proc_terminate($worker[0]);
                    proc_close($worker[0]);
                }
            }
            DB::table('capacity_allocations')->where('pool_key', $pool)->delete();
            // The committed reconciliation audit is append-only; preserve its attempt evidence.
            DB::table('execution_attempts')->whereIn('id', [$winnerAttempt, $contenderAttempt])->delete();
            DB::table('capacity_pools')->where('pool_key', $pool)->delete();
            foreach (glob($barrier.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($barrier);
        }
    }

    public function test_released_capacity_history_allows_reallocation_to_a_new_pending_attempt(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'reallocation-pool', 'limit_value' => 1, 'version' => 1]);
        $historicalAttempt = CanonicalIdentifier::generate()->value;
        DB::table('execution_attempts')->insert([
            'id' => $historicalAttempt, 'owner' => 'Provisioning', 'operation' => 'provisioning.create',
            'context_key' => 'tenant-1', 'request_key' => 'released-history', 'fingerprint' => hash('sha256', 'released-history'),
            'request_binding' => null, 'retry_count' => 0, 'status' => 'aborted', 'outcome_key' => null,
            'created_at' => now(), 'completed_at' => null,
        ]);
        $historicalAllocation = CanonicalIdentifier::generate()->value;
        DB::table('capacity_allocations')->insert([
            'id' => $historicalAllocation, 'pool_key' => 'reallocation-pool', 'subject_key' => 'subject-1',
            'attempt_id' => $historicalAttempt, 'state' => 'released', 'expires_at' => now()->addMinute(), 'created_at' => now(),
        ]);
        $capacity = new CapacityReservation;
        $envelope = $this->envelope();
        $reallocated = $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'reallocate',
            hash('sha256', 'reallocate'), 'actor-1', function (string $pending) use ($capacity): string {
                $allocation = $capacity->reserve('reallocation-pool', 'subject-1', $pending, 60);
                $capacity->convert('reallocation-pool', $allocation, $pending);

                return $allocation;
            });
        $committedAttempt = DB::table('execution_attempts')->where('outcome_key', $reallocated)->first();

        self::assertNotSame($historicalAllocation, $reallocated);
        self::assertNotNull($committedAttempt);
        self::assertSame('committed', $committedAttempt->status);
        $this->assertDatabaseHas('capacity_allocations', [
            'id' => $historicalAllocation, 'subject_key' => 'subject-1', 'attempt_id' => $historicalAttempt, 'state' => 'released',
        ]);
        $this->assertDatabaseHas('capacity_allocations', [
            'id' => $reallocated, 'subject_key' => 'subject-1', 'attempt_id' => $committedAttempt->id, 'state' => 'consumed',
        ]);
        $this->assertSame(2, DB::table('capacity_allocations')->where('pool_key', 'reallocation-pool')->count());
    }

    public function test_uncertain_capacity_history_blocks_reallocation_for_a_new_pending_attempt(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'uncertain-pool', 'limit_value' => 2, 'version' => 1]);
        $uncertainAttempt = CanonicalIdentifier::generate()->value;
        DB::table('execution_attempts')->insert([
            'id' => $uncertainAttempt, 'owner' => 'Provisioning', 'operation' => 'provisioning.create',
            'context_key' => 'tenant-1', 'request_key' => 'uncertain-history', 'fingerprint' => hash('sha256', 'uncertain-history'),
            'request_binding' => null, 'retry_count' => 0, 'status' => 'uncertain', 'outcome_key' => null,
            'created_at' => now(), 'completed_at' => null,
        ]);
        DB::table('capacity_allocations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'pool_key' => 'uncertain-pool', 'subject_key' => 'subject-1',
            'attempt_id' => $uncertainAttempt, 'state' => 'uncertain', 'expires_at' => now()->addMinute(), 'created_at' => now(),
        ]);
        $capacity = new CapacityReservation;
        $envelope = $this->envelope();
        $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'uncertain-reallocate',
            hash('sha256', 'uncertain-reallocate'), 'actor-1', function (string $pending) use ($capacity): string {
                try {
                    $capacity->reserve('uncertain-pool', 'subject-1', $pending, 60);
                    $this->fail('Uncertain allocation was reused.');
                } catch (InvalidArgumentException $error) {
                    $this->assertSame('Allocation conflict.', $error->getMessage());
                }

                return 'uncertain-fence-checked';
            });
        $this->assertDatabaseHas('capacity_allocations', ['pool_key' => 'uncertain-pool', 'subject_key' => 'subject-1', 'attempt_id' => $uncertainAttempt, 'state' => 'uncertain']);
        $this->assertSame(1, DB::table('capacity_allocations')->where('pool_key', 'uncertain-pool')->count());
    }

    public function test_unknown_pool_and_unregistered_event_fail_closed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CapacityReservation)->reserve('missing', 'subject', CanonicalIdentifier::generate()->value, 60);
    }

    public function test_uncertain_attempt_is_fenced_until_authoritative_noncommit(): void
    {
        $reconciler = new AttemptReconciler;
        $args = ['Provisioning', 'provisioning.create', 'tenant-1', 'uncertain-1', hash('sha256', 'request')];
        $id = $reconciler->fence(...$args);
        $this->assertSame($id, $reconciler->fence(...$args));
        $envelope = $this->envelope();
        try {
            $envelope->execute(...[...$args, 'actor-1', fn (string $attempt): string => 'unexpected']);
            $this->fail('Uncertain operation replayed.');
        } catch (InvalidArgumentException) {
            $this->assertSame('uncertain', DB::table('execution_attempts')->where('id', $id)->value('status'));
        }
        foreach ([null, true] as $unresolved) {
            try {
                $reconciler->proveNoncommit($id, fn (): ?bool => $unresolved);
                $this->fail('Unverified noncommit was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertSame('uncertain', DB::table('execution_attempts')->where('id', $id)->value('status'));
            }
        }
        $reconciler->proveNoncommit($id, fn (): bool => false);
        $this->assertSame('aborted', DB::table('execution_attempts')->where('id', $id)->value('status'));
        $this->expectException(InvalidArgumentException::class);
        $envelope->execute(...[...$args, 'actor-1', fn (string $attempt): string => 'unexpected']);
    }

    public function test_uncertain_attempt_rejects_effect_identity_drift(): void
    {
        $reconciler = new AttemptReconciler;
        $args = ['Provisioning', 'provisioning.create', 'tenant-effect', 'uncertain-effect', hash('sha256', 'effect-request')];
        $effects = [hash('sha256', 'effect-b'), hash('sha256', 'effect-a')];
        $expectedEffects = $effects;
        sort($expectedEffects, SORT_STRING);
        $id = $reconciler->fence(...array_merge($args, [null, $effects]));

        self::assertSame($id, $reconciler->fence(...array_merge($args, [null, array_reverse($effects)])));
        self::assertSame($expectedEffects, json_decode((string) DB::table('execution_attempts')->where('id', $id)->value('effect_keys'), true, flags: JSON_THROW_ON_ERROR));

        try {
            $reconciler->fence(...array_merge($args, [null, [hash('sha256', 'effect-c')]]));
            self::fail('An existing uncertain attempt accepted a changed effect identity.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Attempt identity conflict.', $exception->getMessage());
        }

        self::assertSame($expectedEffects, json_decode((string) DB::table('execution_attempts')->where('id', $id)->value('effect_keys'), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_committed_reconciliation_rejects_audit_with_wrong_operation_or_actor(): void
    {
        $reconciler = new AttemptReconciler;
        $attempt = $reconciler->fence('Provisioning', 'provisioning.create', 'tenant-audit', 'audit-mismatch', hash('sha256', 'request'));
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $attempt,
            'owner' => 'Provisioning',
            'event' => 'provisioning.archive',
            'actor_key' => 'different-actor',
            'context_key' => 'tenant-audit',
            'facts' => json_encode((object) [], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);

        try {
            $reconciler->recordCommitted($attempt, 'Provisioning', 'provisioning.create', 'actor-1', 'tenant-audit', 'entity-1');
            self::fail('Mismatched audit evidence committed an uncertain attempt.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Committed outcome audit identity is unavailable.', $error->getMessage());
        }

        self::assertSame('uncertain', DB::table('execution_attempts')->where('id', $attempt)->value('status'));
        self::assertSame(1, DB::table('mandatory_audit')->where('attempt_id', $attempt)->count());
    }

    public function test_committed_reconciliation_rejects_duplicate_audit_identity(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'pool-audit-duplicate', 'limit_value' => 1, 'version' => 1]);
        $reconciler = new AttemptReconciler;
        $attempt = $reconciler->fence('Provisioning', 'provisioning.create', 'tenant-audit', 'duplicate-audit', hash('sha256', 'request'));
        $allocation = CanonicalIdentifier::generate()->value;
        DB::table('capacity_allocations')->insert([
            'id' => $allocation, 'pool_key' => 'pool-audit-duplicate', 'subject_key' => 'subject-1',
            'attempt_id' => $attempt, 'state' => 'uncertain', 'expires_at' => now()->addMinute(), 'created_at' => now(),
        ]);
        foreach ([['Provisioning', 'provisioning.create', 'actor-1'], ['Provisioning', 'provisioning.archive', 'actor-1']] as [$owner, $event, $actor]) {
            DB::table('mandatory_audit')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attempt,
                'owner' => $owner, 'event' => $event, 'actor_key' => $actor, 'context_key' => 'tenant-audit',
                'facts' => json_encode((object) [], JSON_THROW_ON_ERROR), 'occurred_at' => now(),
            ]);
        }

        try {
            $reconciler->recordCommitted($attempt, 'Provisioning', 'provisioning.create', 'actor-1', 'tenant-audit', 'entity-1');
            self::fail('Duplicate audit evidence committed an uncertain attempt.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Committed outcome audit identity is unavailable.', $error->getMessage());
        }

        self::assertSame('uncertain', DB::table('execution_attempts')->where('id', $attempt)->value('status'));
        self::assertSame(2, DB::table('mandatory_audit')->where('attempt_id', $attempt)->count());
        $this->assertDatabaseHas('capacity_allocations', ['id' => $allocation, 'state' => 'uncertain']);
    }

    public function test_committed_reconciliation_records_exact_audit_identity_when_missing(): void
    {
        $reconciler = new AttemptReconciler;
        $attempt = $reconciler->fence('Provisioning', 'provisioning.create', 'tenant-audit', 'audit-missing', hash('sha256', 'request'));
        $reconciler->recordCommitted($attempt, 'Provisioning', 'provisioning.create', 'actor-1', 'tenant-audit', 'entity-1');

        self::assertSame('committed', DB::table('execution_attempts')->where('id', $attempt)->value('status'));
        $this->assertDatabaseHas('mandatory_audit', [
            'attempt_id' => $attempt,
            'owner' => 'Provisioning',
            'event' => 'provisioning.create',
            'actor_key' => 'actor-1',
            'context_key' => 'tenant-audit',
        ]);
    }

    public function test_outbox_claim_requires_registered_event_and_receipt(): void
    {
        $envelope = $this->envelope();
        $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'delivery', hash('sha256', 'delivery'), 'actor-1',
            function (string $id) use ($envelope): string {
                $envelope->recordEvent($id, 'provisioning.created', 'Provisioning', ['result' => 'ok']);

                return 'entity-1';
            });
        $events = new EventRegistry;
        $events->register('provisioning.created', 'Provisioning');
        $delivery = new OutboxDelivery($events);
        $claim = $delivery->claim('Provisioning', 60);
        $this->assertNotNull($claim);
        $this->assertSame('provisioning.created', $claim['event']);
        $this->assertNull($delivery->claim('Provisioning', 60));
        try {
            $delivery->acknowledge($claim['id'], CanonicalIdentifier::generate()->value, 'receipt');
            $this->fail('Stale worker acknowledged delivery.');
        } catch (InvalidArgumentException) {
            $this->assertSame('claimed', DB::table('durable_outbox')->where('id', $claim['id'])->value('delivery_state'));
        }
        $delivery->acknowledge($claim['id'], $claim['token'], 'receipt');
        $this->assertSame('delivered', DB::table('durable_outbox')->where('id', $claim['id'])->value('delivery_state'));
        $this->assertNull($delivery->claim('Provisioning', 60));
    }

    public function test_expired_outbox_claim_requires_verified_non_delivery_before_retry(): void
    {
        $envelope = $this->envelope();
        $envelope->execute('Provisioning', 'provisioning.create', 'tenant-1', 'timeout', hash('sha256', 'timeout'), 'actor-1',
            function (string $id) use ($envelope): string {
                $envelope->recordEvent($id, 'provisioning.created', 'Provisioning', []);

                return 'entity-2';
            });
        $events = new EventRegistry;
        $events->register('provisioning.created', 'Provisioning');
        $delivery = new OutboxDelivery($events);
        $claim = $delivery->claim('Provisioning', 30);
        $this->assertNotNull($claim);
        DB::table('durable_outbox')->where('id', $claim['id'])->update(['claimed_until' => now()->subSecond()]);
        $delivery->fenceExpired($claim['id']);
        $this->assertNull($delivery->claim('Provisioning', 30));
        try {
            $delivery->proveNotDelivered($claim['id'], fn (): bool => false);
            $this->fail('Unproven non-delivery was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertSame('uncertain', DB::table('durable_outbox')->where('id', $claim['id'])->value('delivery_state'));
        }
        $delivery->proveNotDelivered($claim['id'], fn (): bool => true);
        $this->assertNotNull($delivery->claim('Provisioning', 30));
    }

    public function test_noncommit_proof_releases_only_uncommitted_reservation(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'pool-recovery', 'limit_value' => 1, 'version' => 1]);
        $reconciler = new AttemptReconciler;
        $id = $reconciler->fence('Provisioning', 'provisioning.create', 'tenant-1', 'recovery', hash('sha256', 'recovery'));
        DB::table('capacity_allocations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'pool_key' => 'pool-recovery', 'subject_key' => 'subject-1',
            'attempt_id' => $id, 'state' => 'uncertain', 'expires_at' => now()->addMinute(), 'created_at' => now(),
        ]);
        $reconciler->proveNoncommit($id, fn (): bool => false);
        $this->assertSame('released', DB::table('capacity_allocations')->value('state'));
        $this->assertSame(0, DB::table('capacity_allocations')->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
    }

    public function test_committed_reconciliation_consumes_uncertain_capacity_and_keeps_it_counted(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'pool-committed-recovery', 'limit_value' => 1, 'version' => 1]);
        $reconciler = new AttemptReconciler;
        $attempt = $reconciler->fence('Provisioning', 'provisioning.create', 'tenant-1', 'committed-recovery', hash('sha256', 'committed-recovery'));
        $allocation = CanonicalIdentifier::generate()->value;
        DB::table('capacity_allocations')->insert([
            'id' => $allocation, 'pool_key' => 'pool-committed-recovery', 'subject_key' => 'subject-1',
            'attempt_id' => $attempt, 'state' => 'uncertain', 'expires_at' => now()->addMinute(), 'created_at' => now(),
        ]);

        $reconciler->recordCommitted($attempt, 'Provisioning', 'provisioning.create', 'actor-1', 'tenant-1', 'entity-1');

        $this->assertDatabaseHas('capacity_allocations', ['id' => $allocation, 'state' => 'consumed']);
        $this->assertSame('committed', DB::table('execution_attempts')->where('id', $attempt)->value('status'));
        $this->assertSame(1, DB::table('capacity_allocations')->where('pool_key', 'pool-committed-recovery')
            ->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count());
        $this->envelope()->execute('Provisioning', 'provisioning.create', 'tenant-1', 'committed-recovery-contender',
            hash('sha256', 'committed-recovery-contender'), 'actor-1', function (string $pending): string {
                try {
                    (new CapacityReservation)->reserve('pool-committed-recovery', 'subject-2', $pending, 60);
                    $this->fail('Committed capacity was made available after reconciliation.');
                } catch (InvalidArgumentException $error) {
                    $this->assertSame('Capacity unavailable.', $error->getMessage());
                }

                return 'capacity-remains-consumed';
            });
    }

    public function test_domain_boundary_revalidates_under_lock_and_keeps_ownership_separate(): void
    {
        $boundary = new DomainTransactionBoundary($this->envelope());
        $this->assertSame('ownership', $boundary->ownershipRegistry(fn (): string => 'ownership'));
        $this->assertSame('installation', $boundary->protectedInstallation(fn (): string => 'installation'));
        try {
            $boundary->provision('Provisioning', 'provisioning.create', 'tenant-1', 'stale', hash('sha256', 'stale'), 'actor-1',
                fn (): bool => false, fn (string $id): string => 'invalid');
            $this->fail('Stale creator was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertSame($this->initialCounts['execution_attempts'] + 0, DB::table('execution_attempts')->count());
        }
        $this->assertSame('entity-1', $boundary->provision('Provisioning', 'provisioning.create', 'tenant-1', 'valid',
            hash('sha256', 'valid'), 'actor-1', fn (): bool => true, fn (string $id): string => 'entity-1'));
    }

    public function test_explicit_initialization_preserves_existing_version_and_override(): void
    {
        $sync = new InitializationSynchronization;
        $writes = 0;
        $this->assertSame(3, $sync->ensureAbsentOnly('Security', 'security.limit', 3, fn (): ?int => null,
            function () use (&$writes): void {
                $writes++;
            }));
        $this->assertSame(7, $sync->ensureAbsentOnly('Security', 'security.limit', 3, fn (): ?int => 7,
            function () use (&$writes): void {
                $writes++;
            }));
        $this->assertSame(1, $writes);
        $this->expectException(InvalidArgumentException::class);
        $sync->ensureAbsentOnly('Security', 'security.limit', 3, fn (): ?int => 0, function (): void {
            // Existing malformed version must fail before write.
        });
    }

    public function test_observability_emits_only_bounded_metadata(): void
    {
        Log::spy();
        $id = CanonicalIdentifier::generate()->value;
        (new ExecutionObservation)->record('uncertain', $id);
        Log::shouldHaveReceived('info')->once()->with('execution.transition', ['phase' => 'uncertain', 'attempt' => $id]);
        $this->expectException(InvalidArgumentException::class);
        (new ExecutionObservation)->record('private payload', $id);
    }

    public function test_postgresql_transaction_lock_fences_a_second_connection(): void
    {
        config(['database.connections.gf01c_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf01c_second');
        $second->beginTransaction();
        try {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['gf01c-race']);
            $result = $second->selectOne('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0)) AS acquired', ['gf01c-race']);
            $this->assertFalse($result->acquired);
        } finally {
            $second->rollBack();
            DB::purge('gf01c_second');
        }
    }

    public function test_capacity_writers_wait_for_attempt_status_and_pool_and_reject_confirmed_abort(): void
    {
        config(['database.connections.capacity_peer' => config('database.connections.pgsql')]);
        $peer = DB::connection('capacity_peer');
        $attempt = CanonicalIdentifier::generate()->value;
        $pool = 'race-'.$attempt;
        $capacity = new CapacityReservation;
        $peer->table('capacity_pools')->insert(['pool_key' => $pool, 'limit_value' => 1, 'version' => 1]);
        $peer->table('execution_attempts')->insert([
            'id' => $attempt, 'owner' => 'Provisioning', 'operation' => 'provisioning.create',
            'context_key' => $pool, 'request_key' => $attempt, 'fingerprint' => hash('sha256', $attempt),
            'status' => 'pending', 'created_at' => now(),
        ]);
        DB::statement("SET LOCAL lock_timeout = '150ms'");
        $reserve = fn () => $capacity->reserve($pool, 'target', $attempt, 60);
        $allocation = CanonicalIdentifier::generate()->value;
        $convert = fn () => $capacity->convert($pool, $allocation, $attempt);
        try {
            $peer->beginTransaction();
            $peer->table('capacity_pools')->where('pool_key', $pool)->lockForUpdate()->first();
            $this->expectCapacityWait($reserve);
            $peer->rollBack();

            // Model a previously reserved slot without retaining a live allocation between suites.
            DB::beginTransaction();
            DB::table('capacity_allocations')->insert([
                'id' => $allocation, 'pool_key' => $pool, 'subject_key' => 'target', 'attempt_id' => $attempt,
                'state' => 'reserved', 'created_at' => now(), 'expires_at' => now()->addMinute(),
            ]);
            $peer->beginTransaction();
            $peer->statement("SET LOCAL lock_timeout = '2s'");
            self::assertSame(1, $peer->table('execution_attempts')->where('id', $attempt)->update(['status' => 'aborted']));
            $this->expectCapacityWait($reserve);
            $this->expectCapacityWait($convert);
            $peer->commit();
            foreach ([$reserve, $convert] as $write) {
                try {
                    $write();
                    self::fail('An aborted attempt admitted a capacity write.');
                } catch (InvalidArgumentException $error) {
                    self::assertSame('Allocation requires a pending operation.', $error->getMessage());
                }
            }
            self::assertSame('aborted', DB::table('execution_attempts')->where('id', $attempt)->value('status'));
            self::assertDatabaseHas('capacity_allocations', ['id' => $allocation, 'state' => 'reserved']);
            DB::rollBack();
            self::assertFalse($peer->table('capacity_allocations')->where('attempt_id', $attempt)->exists());
            self::assertDatabaseMissing('capacity_allocations', ['attempt_id' => $attempt]);
        } finally {
            if ($peer->transactionLevel() > 0) {
                $peer->rollBack();
            }
            DB::purge('capacity_peer');
        }
    }

    private function expectCapacityWait(callable $write): void
    {
        try {
            $write();
            self::fail('The competing capacity writer did not wait.');
        } catch (QueryException $error) {
            self::assertSame('55P03', $error->getCode());
        }
    }

    public function test_expired_allocation_cannot_be_converted_inside_atomic_commit(): void
    {
        DB::table('capacity_pools')->insert(['pool_key' => 'expiry-pool', 'limit_value' => 1, 'version' => 1]);
        $capacity = new CapacityReservation;
        try {
            $this->envelope()->execute('Provisioning', 'provisioning.create', 'tenant-1', 'expiry', hash('sha256', 'expiry'), 'actor-1',
                function (string $attempt) use ($capacity): string {
                    $allocation = $capacity->reserve('expiry-pool', 'subject-1', $attempt, 60);
                    DB::table('capacity_allocations')->where('id', $allocation)->update([
                        'created_at' => now()->subMinutes(2), 'expires_at' => now()->subSecond(),
                    ]);
                    $capacity->convert('expiry-pool', $allocation, $attempt);

                    return $allocation;
                });
            $this->fail('Expired reservation was converted.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, DB::table('capacity_allocations')->count());
        }
    }

    public function test_audit_and_outbox_cannot_attach_to_another_owner(): void
    {
        $id = $this->envelope()->execute('Provisioning', 'provisioning.create', 'tenant-1', 'binding',
            hash('sha256', 'binding'), 'actor-1', fn (string $attempt): string => $attempt);
        try {
            DB::transaction(fn () => DB::table('mandatory_audit')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $id, 'owner' => 'Other',
                'event' => 'provisioning.create', 'actor_key' => 'actor-1', 'context_key' => 'tenant-1',
                'facts' => '{}', 'occurred_at' => now(),
            ]));
            $this->fail('Foreign audit owner was accepted.');
        } catch (QueryException) {
            $this->assertSame($this->initialCounts['mandatory_audit'] + 1, DB::table('mandatory_audit')->count());
        }
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('durable_outbox')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $id, 'owner' => 'Other',
            'event' => 'provisioning.created', 'payload' => '{}', 'created_at' => now(),
        ]));
    }
}
