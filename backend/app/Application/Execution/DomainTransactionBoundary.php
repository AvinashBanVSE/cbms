<?php

declare(strict_types=1);

namespace App\Application\Execution;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Separate locks for protected installation and Ownership Registry; neither creates records. */
final class DomainTransactionBoundary
{
    public function __construct(private readonly ExecutionTransaction $transactions) {}

    /**
     * Validate the current creator, version, mandatory records and exact target inside the lock.
     * All domain writes, capacity conversion, audit and event capture share this transaction.
     *
     * @param  callable(): bool  $current
     * @param  callable(string): (string|ExecutionOutcome)  $write
     * @param  null|callable(): void  $replay
     */
    public function provision(string $owner, string $operation, string $context, string $key, string $fingerprint, string $actor, callable $current, callable $write, ?string $requestBinding = null, ?callable $replay = null, bool $controlledRetry = false): string
    {
        return $this->transactions->execute($owner, $operation, $context, $key, $fingerprint, $actor,
            function (string $attempt) use ($current, $write): string|ExecutionOutcome {
                if ($current() !== true) {
                    throw new InvalidArgumentException('Stale provisioning prerequisites.');
                }

                return $write($attempt);
            }, $requestBinding, controlledRetry: $controlledRetry, onCommittedReplay: $replay);
    }

    /**
     * Console-only installation guard; sole identity and authority records arrive at GF-02A/05C.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $assertEligibleAndWrite
     * @return TResult
     */
    public function protectedInstallation(callable $assertEligibleAndWrite): mixed
    {
        return $this->locked('protected-installation-singleton', $assertEligibleAndWrite);
    }

    /** Ownership writes remain independent from ordinary entity/account provisioning. */
    public function ownershipRegistry(callable $authorizedWrite): mixed
    {
        return $this->locked('ownership-registry', $authorizedWrite);
    }

    private function locked(string $key, callable $work): mixed
    {
        return DB::transaction(function () use ($key, $work): mixed {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);

            return $work();
        }, 3);
    }
}
