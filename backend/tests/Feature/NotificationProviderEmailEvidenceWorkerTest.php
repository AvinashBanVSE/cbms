<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryAttemptState;
use App\Application\Communication\NotificationDeliveryLedger;
use App\Application\Communication\NotificationDeliveryState;
use App\Application\Communication\NotificationProviderEmailEvidenceAccess;
use App\Application\Communication\NotificationProviderEmailEvidenceWorker;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderEmailEvidenceAdapter;
use App\Application\Communication\ProviderEmailEvidenceConnection;
use App\Application\Communication\ProviderEmailEvidenceCredential;
use App\Application\Communication\ProviderEmailEvidenceInquiry;
use App\Application\Communication\ProviderEmailEvidenceResult;
use App\Application\Communication\ProviderEmailEvidenceState;
use App\Application\Communication\ProviderEmailSubmissionResult;
use App\Application\Communication\ProviderEmailSubmissionState;
use App\Application\Communication\ProviderRouteSelectionCandidate;
use App\Application\Communication\ZohoCpaasDataCenter;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationProviderEmailEvidenceWorkerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_evidence_worker_reconciles_only_the_exact_awaiting_attempt(): void
    {
        $adapter = new class implements ProviderEmailEvidenceAdapter
        {
            public int $calls = 0;

            public function identity(): string
            {
                return 'test.notification_evidence';
            }

            public function version(): int
            {
                return 1;
            }

            public function inquire(
                ProviderEmailEvidenceInquiry $inquiry,
                ProviderEmailEvidenceConnection $connection,
                ProviderEmailEvidenceCredential $credential,
            ): ProviderEmailEvidenceResult {
                $this->calls++;

                return new ProviderEmailEvidenceResult(
                    $inquiry->attemptReference,
                    ProviderEmailEvidenceState::ConfirmedDelivered,
                    'provider-delivery-1',
                );
            }
        };
        $registry = new ProviderAdapterRegistry;
        $registry->register(new ProviderAdapterDefinition(
            'test.notification_evidence',
            1,
            [ProviderChannel::Email->value => [ProviderAdapterCapability::StatusInquiry]],
            emailEvidenceAdapter: $adapter,
        ));
        $ledger = new NotificationDeliveryLedger;
        $actor = CanonicalIdentifier::generate();
        $connectionId = CanonicalIdentifier::generate();
        $attempt = $this->awaitingAttempt($ledger, $actor, $connectionId);
        $connection = new ProviderEmailEvidenceConnection(
            'test.notification_evidence', 1, $connectionId->value, 7,
            'credential.notification.evidence', 2, ZohoCpaasDataCenter::India,
        );
        $credential = new ProviderEmailEvidenceCredential(
            'credential.notification.evidence', 2, 'synthetic-evidence-token',
        );
        $access = new class($attempt, $connection, $credential) implements NotificationProviderEmailEvidenceAccess
        {
            public function __construct(
                private CanonicalIdentifier $attempt,
                private ProviderEmailEvidenceConnection $connection,
                private ProviderEmailEvidenceCredential $credential,
            ) {}

            public function evidence(
                CanonicalIdentifier $attempt,
                string $recipientReference,
                string $connectionId,
                int $connectionVersion,
            ): array {
                return [
                    'recipient_reference' => 'account-recipient',
                    'inquiry' => new ProviderEmailEvidenceInquiry(
                        'notification-attempt.'.$this->attempt->value, 'person@example.test',
                    ),
                    'connection' => $this->connection,
                    'credential' => $this->credential,
                ];
            }
        };

        (new NotificationProviderEmailEvidenceWorker($ledger, $registry, $access))
            ->reconcile($attempt, $actor, CarbonImmutable::now(), 'reconcile generic evidence');

        self::assertSame(1, $adapter->calls);
        self::assertSame(NotificationDeliveryAttemptState::Closed->value,
            DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
        self::assertSame(NotificationDeliveryState::Completed->value,
            DB::table('communication_notification_deliveries')->where('id', DB::table(
                'communication_notification_delivery_attempts')->where('id', $attempt->value)->value('delivery_id'))
                ->value('state'));
    }

    public function test_evidence_worker_rejects_changed_credential_binding_before_inquiry(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification provider evidence binding is unavailable or stale.');
        $ledger = new NotificationDeliveryLedger;
        $actor = CanonicalIdentifier::generate();
        $connectionId = CanonicalIdentifier::generate();
        $attempt = $this->awaitingAttempt($ledger, $actor, $connectionId);
        $connection = new ProviderEmailEvidenceConnection(
            'test.notification_evidence', 1, $connectionId->value, 7,
            'credential.changed', 2, ZohoCpaasDataCenter::India,
        );
        $credential = new ProviderEmailEvidenceCredential('credential.changed', 2, 'synthetic-token');
        $access = new class($attempt, $connection, $credential) implements NotificationProviderEmailEvidenceAccess
        {
            public function __construct(
                private CanonicalIdentifier $attempt,
                private ProviderEmailEvidenceConnection $connection,
                private ProviderEmailEvidenceCredential $credential,
            ) {}

            public function evidence(
                CanonicalIdentifier $attempt,
                string $recipientReference,
                string $connectionId,
                int $connectionVersion,
            ): array {
                return [
                    'recipient_reference' => 'account-recipient',
                    'inquiry' => new ProviderEmailEvidenceInquiry(
                        'notification-attempt.'.$this->attempt->value, 'person@example.test',
                    ),
                    'connection' => $this->connection,
                    'credential' => $this->credential,
                ];
            }
        };

        (new NotificationProviderEmailEvidenceWorker($ledger, new ProviderAdapterRegistry, $access))
            ->reconcile($attempt, $actor, CarbonImmutable::now(), 'reject changed evidence binding');
    }

    private function awaitingAttempt(
        NotificationDeliveryLedger $ledger,
        CanonicalIdentifier $actor,
        CanonicalIdentifier $connectionId,
    ): CanonicalIdentifier {
        $delivery = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            CanonicalIdentifier::generate(), 1, 3, $connectionId, 7,
            'credential.notification.evidence', 2, 'sender.notification',
        );

        return DB::transaction(function () use ($ledger, $delivery, $actor, $route): CanonicalIdentifier {
            $ledger->materializePending($delivery, null, null, 'account-recipient', 'account.security',
                'email', 'generic-evidence-key-'.$delivery->value, CarbonImmutable::now()->addHour(), $actor,
                'materialize generic evidence');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim generic evidence');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor,
                'prepare generic evidence', $route);
            $ledger->beginAttempt($attempt, 1, $actor, 'begin generic evidence');
            $ledger->recordProviderEmailSubmission(
                'notification-attempt.'.$attempt->value,
                new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation),
                CarbonImmutable::now(), $actor, 'record accepted submission',
            );

            return $attempt;
        });
    }
}
