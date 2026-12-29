<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Generic provider-email evidence boundary. It reconciles only an exact
 * persisted Attempt and never treats an inquiry failure as delivery failure.
 */
final readonly class NotificationProviderEmailEvidenceWorker
{
    public function __construct(
        private NotificationDeliveryLedger $deliveries,
        private ProviderAdapterRegistry $adapters,
        private NotificationProviderEmailEvidenceAccess $access,
    ) {}

    public function reconcile(
        CanonicalIdentifier $attempt,
        CanonicalIdentifier $actor,
        CarbonImmutable $observedAt,
        string $reason,
    ): void {
        $this->requireIndependentCommit();
        $snapshot = DB::transaction(fn (): array => $this->deliveries->providerEvidenceSnapshot($attempt));
        $resolved = $this->access->evidence(
            $attempt,
            $snapshot['recipient_reference'],
            $snapshot['connection_reference'],
            $snapshot['connection_version'],
        );
        $inquiry = $resolved['inquiry'];
        $connection = $resolved['connection'];
        $credential = $resolved['credential'];
        $this->assertExactBinding($snapshot, $resolved['recipient_reference'], $inquiry, $connection, $credential);
        $adapter = $this->adapters->requireEmailEvidenceAdapter(
            $connection->adapterIdentity,
            $connection->adapterVersion,
        );

        try {
            $result = $adapter->inquire($inquiry, $connection, $credential);
        } catch (Throwable) {
            $result = new ProviderEmailEvidenceResult(
                $inquiry->attemptReference,
                ProviderEmailEvidenceState::OutcomeUnknown,
            );
        }

        DB::transaction(function () use ($attempt, $snapshot, $result, $actor, $observedAt, $reason): void {
            $current = $this->deliveries->providerEvidenceSnapshot($attempt);
            if ($current !== $snapshot || $result->attemptReference !== $snapshot['attempt_reference']) {
                throw new InvalidArgumentException('Notification provider evidence binding changed.');
            }

            $this->deliveries->recordProviderEmailEvidence($result, $observedAt, $actor, $reason);
            if (in_array($result->state, [
                ProviderEmailEvidenceState::ConfirmedDelivered,
                ProviderEmailEvidenceState::ConfirmedNonDelivery,
            ], true)) {
                $this->deliveries->reconcileAttemptEvidence(
                    $attempt,
                    $snapshot['attempt_revision'],
                    $snapshot['delivery_revision'],
                    $actor,
                    $reason,
                );
            }
        });
    }

    /**
     * @param  array{attempt_reference:string,attempt_revision:int,delivery_revision:int,recipient_reference:string,connection_reference:string,connection_version:int,credential_reference:string,credential_generation:int}  $snapshot
     */
    private function assertExactBinding(
        array $snapshot,
        string $recipientReference,
        ProviderEmailEvidenceInquiry $inquiry,
        ProviderEmailEvidenceConnection $connection,
        ProviderEmailEvidenceCredential $credential,
    ): void {
        if ($recipientReference !== $snapshot['recipient_reference']
            || $inquiry->attemptReference !== $snapshot['attempt_reference']
            || $connection->connectionId !== $snapshot['connection_reference']
            || $connection->configurationVersion !== $snapshot['connection_version']
            || $connection->credentialReference !== $snapshot['credential_reference']
            || $connection->credentialGeneration !== $snapshot['credential_generation']
            || $credential->reference !== $snapshot['credential_reference']
            || $credential->generation !== $snapshot['credential_generation']) {
            throw new InvalidArgumentException('Notification provider evidence binding is unavailable or stale.');
        }
    }

    private function requireIndependentCommit(): void
    {
        if (DB::transactionLevel() !== 0 && ! app()->runningUnitTests()) {
            throw new InvalidArgumentException('Provider evidence work requires an independent commit.');
        }
    }
}
