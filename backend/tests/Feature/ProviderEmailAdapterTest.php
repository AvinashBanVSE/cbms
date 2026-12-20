<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\ProviderEmailCredential;
use App\Application\Communication\ProviderEmailSubmission;
use App\Application\Communication\ProviderEmailSubmissionState;
use App\Application\Communication\SmtpEmailConnectionSettings;
use App\Application\Communication\SmtpEmailProviderAdapter;
use App\Application\Communication\SmtpEmailTlsMode;
use App\Application\Communication\SmtpEmailTransportFactory;
use App\Application\Communication\ZohoCpaasDataCenter;
use App\Application\Communication\ZohoCpaasEmailConnectionSettings;
use App\Application\Communication\ZohoCpaasEmailProviderAdapter;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Assert;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

final class ProviderEmailAdapterTest extends TestCase
{
    public function test_application_registry_exposes_only_the_two_initial_non_qualified_email_adapters(): void
    {
        $registry = app(ProviderAdapterRegistry::class);

        $smtp = $registry->requireCapability(SmtpEmailProviderAdapter::IDENTITY, 1, ProviderChannel::Email, ProviderAdapterCapability::Dispatch);
        $zoho = $registry->requireCapability(ZohoCpaasEmailProviderAdapter::IDENTITY, 1, ProviderChannel::Email, ProviderAdapterCapability::Dispatch);

        self::assertInstanceOf(SmtpEmailProviderAdapter::class, $registry->requireEmailAdapter($smtp->identity, $smtp->version));
        self::assertInstanceOf(ZohoCpaasEmailProviderAdapter::class, $registry->requireEmailAdapter($zoho->identity, $zoho->version));
        self::assertFalse($smtp->supports(ProviderChannel::Email, ProviderAdapterCapability::DeliveryEvidence));
        self::assertFalse($zoho->supports(ProviderChannel::Email, ProviderAdapterCapability::DeliveryEvidence));
        self::assertSame([], $registry->get(SmtpEmailProviderAdapter::IDENTITY, 1)->snapshot()['external_registration_not_applicable_for']);
    }

    public function test_zoho_submission_uses_exact_bound_request_and_acceptance_is_not_delivery(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.zeptomail.eu/v1.1/email' => Http::response(['message' => 'accepted'], 200)]);

        $adapter = new ZohoCpaasEmailProviderAdapter(app(Factory::class));
        $result = $adapter->submit($this->submission(), $this->zohoConnection(), ProviderEmailCredential::zohoCpaas('credential.zoho', 4, 'Zoho-enczapikey synthetic-secret'));

        self::assertSame(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation, $result->state);
        self::assertSame(200, $result->transportStatus);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.zeptomail.eu/v1.1/email'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Zoho-enczapikey synthetic-secret')
                && $request['from']['address'] === 'sender@example.test'
                && $request['to'][0]['email_address']['address'] === 'person@example.test'
                && $request['client_reference'] === 'attempt-04d-1'
                && $request['idempotency_key'] === 'delivery-04d-1'
                && $request['track_opens'] === false
                && $request['track_clicks'] === false;
        });
        self::assertCount(1, Http::recorded());
    }

    public function test_zoho_submission_fences_uncertain_and_rejected_responses_without_retry(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('https://api.zeptomail.com/v1.1/email')
            ->push(['error' => 'bad request'], 400)
            ->push(['error' => 'provider failure'], 503);
        $adapter = new ZohoCpaasEmailProviderAdapter(app(Factory::class));
        $connection = $this->zohoConnection(ZohoCpaasDataCenter::Us);
        $credential = ProviderEmailCredential::zohoCpaas('credential.zoho', 4, 'synthetic-secret');

        self::assertSame(ProviderEmailSubmissionState::Rejected, $adapter->submit($this->submission(), $connection, $credential)->state);
        self::assertSame(ProviderEmailSubmissionState::OutcomeUnknown, $adapter->submit($this->submission(), $connection, $credential)->state);
        self::assertCount(2, Http::recorded());
    }

    public function test_zoho_rejects_wrong_credential_generation_before_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $adapter = new ZohoCpaasEmailProviderAdapter(app(Factory::class));

        $this->expectException(\InvalidArgumentException::class);
        $adapter->submit($this->submission(), $this->zohoConnection(), ProviderEmailCredential::zohoCpaas('credential.zoho', 3, 'synthetic-secret'));
    }

    public function test_smtp_acceptance_and_transport_failure_have_distinct_non_delivery_claiming_results(): void
    {
        $transport = new RecordingEmailTransport;
        $factory = new class($transport) implements SmtpEmailTransportFactory
        {
            public function __construct(private RecordingEmailTransport $transport) {}

            public function create(SmtpEmailConnectionSettings $settings, ProviderEmailCredential $credential): TransportInterface
            {
                Assert::assertSame('credential.smtp', $credential->reference);
                Assert::assertSame(8, $credential->generation);

                return $this->transport;
            }
        };
        $adapter = new SmtpEmailProviderAdapter($factory);
        $credential = ProviderEmailCredential::smtp('credential.smtp', 8, 'smtp-user', 'synthetic-password');
        $connection = new ProviderEmailConnection(SmtpEmailProviderAdapter::IDENTITY, 1, '0a9ed598-5f37-4ef8-a3c0-c76f9bc85989', 2, 'credential.smtp', 8,
            new SmtpEmailConnectionSettings('smtp.example.test', 587, SmtpEmailTlsMode::StartTls));

        self::assertSame(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation, $adapter->submit($this->submission(), $connection, $credential)->state);
        self::assertSame('person@example.test', $transport->message?->getTo()[0]->getAddress());
        $transport->throws = true;
        self::assertSame(ProviderEmailSubmissionState::OutcomeUnknown, $adapter->submit($this->submission(), $connection, $credential)->state);
    }

    public function test_provider_credential_debug_and_serialization_do_not_expose_secret(): void
    {
        $credential = ProviderEmailCredential::smtp('credential.smtp', 1, 'smtp-user', 'synthetic-password');

        self::assertStringNotContainsString('synthetic-password', print_r($credential, true));
        $this->expectException(\LogicException::class);
        serialize($credential);
    }

    private function submission(): ProviderEmailSubmission
    {
        return new ProviderEmailSubmission('attempt-04d-1', 'delivery-04d-1', 'sender@example.test', 'CBMS', 'person@example.test', 'Account Holder', 'Recovery completed', 'Administrative recovery was completed.');
    }

    private function zohoConnection(ZohoCpaasDataCenter $dataCenter = ZohoCpaasDataCenter::Europe): ProviderEmailConnection
    {
        return new ProviderEmailConnection(ZohoCpaasEmailProviderAdapter::IDENTITY, 1, 'a65f2537-1e3e-45f8-a488-90e9d391ae18', 7, 'credential.zoho', 4,
            new ZohoCpaasEmailConnectionSettings($dataCenter));
    }
}

final class RecordingEmailTransport implements TransportInterface
{
    public ?Email $message = null;

    public bool $throws = false;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if ($this->throws) {
            throw new TransportException('synthetic SMTP timeout');
        }
        if ($message instanceof Email) {
            $this->message = $message;
        }

        return null;
    }

    public function __toString(): string
    {
        return 'synthetic transport';
    }
}
