<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryAttemptState;
use App\Application\Communication\NotificationDeliveryLedger;
use App\Application\Communication\NotificationProviderEmailDispatchInput;
use App\Application\Communication\NotificationProviderEmailWorker;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderEmailAdapter;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\ProviderEmailCredential;
use App\Application\Communication\ProviderEmailCredentialResolver;
use App\Application\Communication\ProviderEmailSubmission;
use App\Application\Communication\ProviderEmailSubmissionResult;
use App\Application\Communication\ProviderEmailSubmissionState;
use App\Application\Communication\ProviderRouteSelectionCandidate;
use App\Application\Communication\SmtpEmailConnectionSettings;
use App\Application\Communication\SmtpEmailTlsMode;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationProviderEmailWorkerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_generic_dispatch_binds_the_exact_ledger_snapshot_before_submission(): void
    {
        $adapter = new class implements ProviderEmailAdapter
        {
            public int $calls = 0;

            public function identity(): string
            {
                return 'test.notification_provider';
            }

            public function version(): int
            {
                return 1;
            }

            public function submit(
                ProviderEmailSubmission $submission,
                ProviderEmailConnection $connection,
                ProviderEmailCredential $credential,
            ): ProviderEmailSubmissionResult {
                $this->calls++;

                return new ProviderEmailSubmissionResult(
                    ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation,
                );
            }
        };
        $registry = new ProviderAdapterRegistry;
        $registry->register(new ProviderAdapterDefinition(
            'test.notification_provider',
            1,
            [ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch]],
            emailAdapter: $adapter,
        ));
        $connectionId = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            CanonicalIdentifier::generate(), 1, 3, $connectionId, 7, 'credential.notification', 4,
            'sender.notification',
        );
        $connection = new ProviderEmailConnection(
            'test.notification_provider', 1, $connectionId->value, 7, 'credential.notification', 4,
            new SmtpEmailConnectionSettings('smtp.example.test', 2525, SmtpEmailTlsMode::StartTls),
        );
        $credential = ProviderEmailCredential::smtp('credential.notification', 4, 'test-user', 'test-secret');
        $credentials = new class($credential) implements ProviderEmailCredentialResolver
        {
            public function __construct(private ProviderEmailCredential $credential) {}

            public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
            {
                return $this->credential;
            }
        };
        $ledger = new NotificationDeliveryLedger;
        $attempt = DB::transaction(function () use ($ledger, $delivery, $actor, $route): CanonicalIdentifier {
            $ledger->materializePending($delivery, null, null, 'account-recipient', 'account.security',
                'email', 'generic-dispatch-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize generic notification');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim generic notification');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare generic notification', $route);
            $ledger->beginAttempt($attempt, 1, $actor, 'begin generic notification');

            return $attempt;
        });
        $submission = new ProviderEmailSubmission(
            'notification-attempt.'.$attempt->value,
            'notification_delivery_'.$delivery->value.'_1',
            'sender@example.test', 'CBMS', 'person@example.test', 'Account Holder',
            'Account security notice', 'Account security notice body.',
        );
        $input = new NotificationProviderEmailDispatchInput(
            $submission, 'account-recipient', $route->route->value, 3, 'sender.notification',
        );

        (new NotificationProviderEmailWorker($ledger, $registry, $credentials))->dispatch(
            $attempt, 2, 2, $actor, $input, $connection, $actor,
            CarbonImmutable::now(), 'submit generic notification',
        );

        self::assertSame(1, $adapter->calls);
        self::assertSame(NotificationDeliveryAttemptState::AwaitingEvidence->value,
            DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
    }

    public function test_generic_dispatch_rejects_a_changed_recipient_binding_before_provider_call(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification provider dispatch binding is unavailable or stale.');
        $connectionId = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            CanonicalIdentifier::generate(), 1, 3, $connectionId, 7, 'credential.notification', 4,
            'sender.notification',
        );
        $connection = new ProviderEmailConnection(
            'test.notification_provider', 1, $connectionId->value, 7, 'credential.notification', 4,
            new SmtpEmailConnectionSettings('smtp.example.test', 2525, SmtpEmailTlsMode::StartTls),
        );
        $credential = ProviderEmailCredential::smtp('credential.notification', 4, 'test-user', 'test-secret');
        $credentials = new class($credential) implements ProviderEmailCredentialResolver
        {
            public function __construct(private ProviderEmailCredential $credential) {}

            public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
            {
                return $this->credential;
            }
        };
        $ledger = new NotificationDeliveryLedger;
        $attempt = DB::transaction(function () use ($ledger, $delivery, $actor, $route): CanonicalIdentifier {
            $ledger->materializePending($delivery, null, null, 'account-recipient', 'account.security',
                'email', 'generic-dispatch-binding-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize generic binding');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim generic binding');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare generic binding', $route);
            $ledger->beginAttempt($attempt, 1, $actor, 'begin generic binding');

            return $attempt;
        });
        $submission = new ProviderEmailSubmission(
            'notification-attempt.'.$attempt->value,
            'notification_delivery_'.$delivery->value.'_1',
            'sender@example.test', 'CBMS', 'person@example.test', 'Account Holder',
            'Account security notice', 'Account security notice body.',
        );
        $input = new NotificationProviderEmailDispatchInput(
            $submission, 'changed-recipient', $route->route->value, 3, 'sender.notification',
        );

        (new NotificationProviderEmailWorker($ledger, new ProviderAdapterRegistry, $credentials))->dispatch(
            $attempt, 2, 2, $actor, $input, $connection, $actor,
            CarbonImmutable::now(), 'reject changed recipient binding',
        );
    }
}
