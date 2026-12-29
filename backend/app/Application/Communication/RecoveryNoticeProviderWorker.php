<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Internal provider worker. Provider effects happen only after the dispatch
 * ledger commit and never inside a retryable domain transaction.
 */
final readonly class RecoveryNoticeProviderWorker
{
    public function __construct(
        private RecoveryNoticeAttemptLedger $ledger,
        private ProviderAdapterRegistry $adapters,
        private ProviderEmailCredentialResolver $credentials,
        private RecoveryNoticeProviderAccess $access,
    ) {}

    public function dispatch(CanonicalIdentifier $attempt, CanonicalIdentifier $intent, CanonicalIdentifier $account): void
    {
        $this->requireIndependentCommit();
        try {
            // Route resolution may persist a durable not-dispatched outcome. Keep it
            // outside the pre-dispatch transaction so that outcome is not rolled back
            // together with the provider preflight below.
            $resolved = (new RecoveryNoticeIntentResolver($this->adapters))->resolveWithEligibleRoute($intent, $account);
        } catch (Throwable $exception) {
            // No provider effect was admitted. Close only this prepared attempt;
            // the delivery ledger remains responsible for any durable suppression.
            DB::transaction(function () use ($attempt): void {
                $this->ledger->cancelPreparedIfOpen($attempt, 'dispatch_not_started');
            });

            throw $exception;
        }

        [$adapter, $submission, $connection, $credential] = DB::transaction(function () use ($attempt, $resolved): array {
            $route = $resolved['route'];
            $source = $this->access->sender($route);
            if ($route->senderIdentityReference !== null
                && $source->senderReference !== $route->senderIdentityReference) {
                throw new InvalidArgumentException('Recovery Notice sender identity changed.');
            }
            $connection = $source->connection;
            if ($connection->connectionId !== $route->connectionId?->value
                || $connection->configurationVersion !== $route->connectionVersion
                || $connection->credentialReference !== $route->credentialReference
                || $connection->credentialGeneration !== $route->credentialGeneration) {
                throw new InvalidArgumentException('Recovery Notice connection changed.');
            }

            $adapter = $this->adapters->requireEmailAdapter($connection->adapterIdentity, $connection->adapterVersion);
            $credential = $this->credentials->resolve($connection);
            if ($credential->reference !== $connection->credentialReference
                || $credential->generation !== $connection->credentialGeneration) {
                throw new InvalidArgumentException('Recovery Notice credential changed.');
            }

            $this->ledger->beginDispatch($resolved['intent'], $attempt, $route);
            $row = DB::table('recovery_notice_delivery_attempts')->where('id', $attempt->value)
                ->first(['attempt_reference', 'idempotency_key']);
            $email = DB::table('user_masters')->where('id', $resolved['intent']->accountId)->value('email');
            if ($row === null || ! is_string($email) || $resolved['intent']->message->content !== RecoveryNoticePurposeContract::CONTENT) {
                throw new InvalidArgumentException('Recovery Notice payload unavailable.');
            }
            $attemptReference = DatabaseRow::string($row, 'attempt_reference');
            $idempotencyKey = DatabaseRow::string($row, 'idempotency_key');

            $submission = (new RecoveryNoticeProviderSubmissionFactory)->create(
                $attemptReference,
                $idempotencyKey,
                $source,
                $email,
                '',
                $resolved['intent']->message,
            );

            return [$adapter, $submission, $connection, $credential];
        });

        try {
            $result = $adapter->submit($submission, $connection, $credential);
        } catch (Throwable) {
            // The transport may have sent before losing the response. Never retry here.
            $result = new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown);
        }

        DB::transaction(function () use ($attempt, $result): void {
            $this->ledger->recordSubmission($attempt, $result);
        });
    }

    public function reconcile(CanonicalIdentifier $attempt): void
    {
        $this->requireIndependentCommit();
        [$inquiry, $connection, $credential] = DB::transaction(function () use ($attempt): array {
            $snapshot = $this->ledger->evidenceSnapshot($attempt);
            $access = $this->access->evidence($attempt, $snapshot['connection'], $snapshot['version']);
            $connection = $access['connection'];
            $credential = $access['credential'];
            if ($connection->connectionId !== $snapshot['connection']
                || $connection->configurationVersion !== $snapshot['version']
                || $credential->reference !== $connection->credentialReference
                || $credential->generation !== $connection->credentialGeneration) {
                throw new InvalidArgumentException('Recovery Notice evidence binding changed.');
            }

            return [$snapshot['inquiry'], $connection, $credential];
        });
        $adapter = $this->adapters->requireEmailEvidenceAdapter($connection->adapterIdentity, $connection->adapterVersion);
        try {
            $result = $adapter->inquire($inquiry, $connection, $credential);
        } catch (Throwable) {
            $result = new ProviderEmailEvidenceResult($inquiry->attemptReference, ProviderEmailEvidenceState::OutcomeUnknown);
        }

        DB::transaction(function () use ($attempt, $inquiry, $connection, $result): void {
            $current = $this->ledger->evidenceSnapshot($attempt);
            if ($current['connection'] !== $connection->connectionId
                || $current['version'] !== $connection->configurationVersion
                || $current['inquiry']->attemptReference !== $inquiry->attemptReference
                || $current['inquiry']->recipientAddress !== $inquiry->recipientAddress) {
                throw new InvalidArgumentException('Recovery Notice changed during inquiry.');
            }
            $this->ledger->reconcile($attempt, $result);
        });
    }

    private function requireIndependentCommit(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new InvalidArgumentException('Provider work requires an independent commit.');
        }
    }
}
