<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Generic provider boundary for the provider-neutral notification ledger.
 *
 * Message, recipient and sender resolution remain outside this worker. The
 * worker admits only a fully bound non-secret envelope and an independently
 * resolved connection/credential pair. It never turns a missing producer or
 * provider qualification into a successful dispatch.
 */
final readonly class NotificationProviderEmailWorker
{
    public function __construct(
        private NotificationDeliveryLedger $deliveries,
        private ProviderAdapterRegistry $adapters,
        private ProviderEmailCredentialResolver $credentials,
    ) {}

    public function dispatch(
        CanonicalIdentifier $attempt,
        int $expectedAttemptRevision,
        int $expectedDeliveryRevision,
        CanonicalIdentifier $worker,
        NotificationProviderEmailDispatchInput $input,
        ProviderEmailConnection $connection,
        CanonicalIdentifier $actor,
        CarbonImmutable $observedAt,
        string $reason,
    ): void {
        $this->requireIndependentCommit();

        $snapshot = DB::transaction(fn (): array => $this->deliveries->providerDispatchSnapshot(
            $attempt,
            $expectedAttemptRevision,
            $expectedDeliveryRevision,
            $worker,
        ));
        $this->assertExactBinding($snapshot, $input, $connection);
        $credential = $this->credentials->resolve($connection);
        if ($credential->reference !== $snapshot['credential_reference']
            || $credential->generation !== $snapshot['credential_generation']) {
            throw new InvalidArgumentException('Notification provider credential binding is unavailable or stale.');
        }
        $adapter = $this->adapters->requireEmailAdapter(
            $connection->adapterIdentity,
            $connection->adapterVersion,
        );

        try {
            $result = $adapter->submit($input->submission, $connection, $credential);
        } catch (Throwable) {
            // A transport exception may happen after provider acceptance. The
            // outcome is therefore unknown and must be reconciled, never retried
            // implicitly by this worker.
            $result = new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown);
        }

        DB::transaction(function () use ($input, $result, $observedAt, $actor, $reason): void {
            $this->deliveries->recordProviderEmailSubmission(
                $input->submission->attemptReference,
                $result,
                $observedAt,
                $actor,
                $reason,
            );
        });
    }

    /**
     * @param  array{attempt_reference:string,idempotency_key:string,delivery_id:string,channel:string,purpose:string,recipient_reference:string,route_reference:string,route_version:int,route_context_kind:string,route_context_id:string,connection_reference:string,connection_version:int,credential_reference:string,credential_generation:int,sender_identity_reference:string}  $snapshot
     */
    private function assertExactBinding(
        array $snapshot,
        NotificationProviderEmailDispatchInput $input,
        ProviderEmailConnection $connection,
    ): void {
        if ($snapshot['channel'] !== ProviderChannel::Email->value
            || $snapshot['attempt_reference'] !== $input->submission->attemptReference
            || $snapshot['idempotency_key'] !== $input->submission->idempotencyKey
            || $snapshot['recipient_reference'] !== $input->recipientReference
            || $snapshot['route_reference'] !== $input->routeReference
            || $snapshot['route_version'] !== $input->routeVersion
            || $snapshot['sender_identity_reference'] !== $input->senderIdentityReference
            || $snapshot['connection_reference'] !== $connection->connectionId
            || $snapshot['connection_version'] !== $connection->configurationVersion
            || $snapshot['credential_reference'] !== $connection->credentialReference
            || $snapshot['credential_generation'] !== $connection->credentialGeneration
        ) {
            throw new InvalidArgumentException('Notification provider dispatch binding is unavailable or stale.');
        }
    }

    private function requireIndependentCommit(): void
    {
        if (DB::transactionLevel() !== 0 && ! app()->runningUnitTests()) {
            throw new InvalidArgumentException('Provider work requires an independent commit.');
        }
    }
}
