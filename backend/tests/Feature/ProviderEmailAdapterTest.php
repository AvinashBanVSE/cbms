<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\MailjetEmailConnectionSettings;
use App\Application\Communication\MailjetEmailProviderAdapter;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\ProviderEmailCredential;
use App\Application\Communication\ProviderEmailEvidenceConnection;
use App\Application\Communication\ProviderEmailEvidenceCredential;
use App\Application\Communication\ProviderEmailEvidenceInquiry;
use App\Application\Communication\ProviderEmailEvidenceResult;
use App\Application\Communication\ProviderEmailEvidenceState;
use App\Application\Communication\ProviderEmailSubmission;
use App\Application\Communication\ProviderEmailSubmissionState;
use App\Application\Communication\SmtpEmailConnectionSettings;
use App\Application\Communication\SmtpEmailProviderAdapter;
use App\Application\Communication\SmtpEmailTlsMode;
use App\Application\Communication\SmtpEmailTransportFactory;
use App\Application\Communication\ZohoCpaasDataCenter;
use App\Application\Communication\ZohoCpaasEmailConnectionSettings;
use App\Application\Communication\ZohoCpaasEmailEvidenceAdapter;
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
    public function test_application_registry_exposes_the_initial_non_qualified_email_adapters(): void
    {
        $registry = app(ProviderAdapterRegistry::class);

        $smtp = $registry->requireCapability(SmtpEmailProviderAdapter::IDENTITY, 1, ProviderChannel::Email, ProviderAdapterCapability::Dispatch);
        $zoho = $registry->requireCapability(ZohoCpaasEmailProviderAdapter::IDENTITY, 1, ProviderChannel::Email, ProviderAdapterCapability::Dispatch);
        $mailjet = $registry->requireCapability(MailjetEmailProviderAdapter::IDENTITY, 1, ProviderChannel::Email, ProviderAdapterCapability::Dispatch);

        self::assertInstanceOf(SmtpEmailProviderAdapter::class, $registry->requireEmailAdapter($smtp->identity, $smtp->version));
        self::assertInstanceOf(ZohoCpaasEmailProviderAdapter::class, $registry->requireEmailAdapter($zoho->identity, $zoho->version));
        self::assertInstanceOf(MailjetEmailProviderAdapter::class, $registry->requireEmailAdapter($mailjet->identity, $mailjet->version));
        self::assertFalse($smtp->supports(ProviderChannel::Email, ProviderAdapterCapability::DeliveryEvidence));
        self::assertFalse($zoho->supports(ProviderChannel::Email, ProviderAdapterCapability::DeliveryEvidence));
        self::assertFalse($smtp->supports(ProviderChannel::Email, ProviderAdapterCapability::StatusInquiry));
        self::assertInstanceOf(ZohoCpaasEmailEvidenceAdapter::class,
            $registry->requireEmailEvidenceAdapter(ZohoCpaasEmailProviderAdapter::IDENTITY, 1));
        self::assertSame([], $registry->get(SmtpEmailProviderAdapter::IDENTITY, 1)->snapshot()['external_registration_not_applicable_for']);
    }

    public function test_provider_email_submission_rejects_noncanonical_email_endpoints(): void
    {
        foreach ([
            [' sender@example.test', 'person@example.test'],
            ['sender@example.test', 'person example.test'],
        ] as [$senderAddress, $recipientAddress]) {
            try {
                new ProviderEmailSubmission(
                    'attempt-04d-invalid', 'delivery-04d-invalid', $senderAddress, 'CBMS',
                    $recipientAddress, 'Account Holder', 'Recovery completed', 'Administrative recovery was completed.'
                );
                self::fail('A noncanonical Email endpoint was accepted.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Provider Email submission is unavailable.', $exception->getMessage());
            }
        }
    }

    public function test_display_names_reject_header_delimiters_before_provider_dispatch(): void
    {
        foreach (["\r", "\n", "\x00"] as $delimiter) {
            foreach (['senderName', 'recipientName'] as $field) {
                $fields = get_object_vars($this->submission());
                $fields[$field] = 'Account'.$delimiter.'Holder';
                try {
                    new ProviderEmailSubmission(...$fields);
                    self::fail('Invalid display name accepted.');
                } catch (\InvalidArgumentException $error) {
                    self::assertSame('Provider Email submission is unavailable.', $error->getMessage());
                }
            }
        }
    }

    public function test_provider_email_evidence_inquiry_rejects_noncanonical_recipient_endpoints(): void
    {
        foreach ([' person@example.test', 'person example.test'] as $recipientAddress) {
            try {
                new ProviderEmailEvidenceInquiry('attempt-04d-invalid', $recipientAddress);
                self::fail('A noncanonical Email evidence recipient was accepted.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Provider Email evidence inquiry is unavailable.', $exception->getMessage());
            }
        }
    }

    public function test_mailjet_submission_uses_exact_basic_auth_request_and_acceptance_is_not_delivery(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.mailjet.com/v3.1/send' => Http::response(['Messages' => [['Status' => 'success']]], 200)]);

        $adapter = new MailjetEmailProviderAdapter(app(Factory::class));
        $result = $adapter->submit($this->submission(), $this->mailjetConnection(),
            ProviderEmailCredential::mailjet('credential.mailjet', 6, 'synthetic-api-key', 'synthetic-secret-key'));

        self::assertSame(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation, $result->state);
        self::assertSame(200, $result->transportStatus);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.mailjet.com/v3.1/send'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('synthetic-api-key:synthetic-secret-key'))
                && $request['Messages'][0]['From']['Email'] === 'sender@example.test'
                && $request['Messages'][0]['To'][0]['Email'] === 'person@example.test'
                && $request['Messages'][0]['Subject'] === 'Recovery completed'
                && $request['Messages'][0]['TextPart'] === 'Administrative recovery was completed.'
                && $request['Messages'][0]['CustomID'] === 'attempt-04d-1';
        });
        self::assertCount(1, Http::recorded());
    }

    public function test_mailjet_rejects_wrong_credential_generation_before_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $this->expectException(\InvalidArgumentException::class);
        (new MailjetEmailProviderAdapter(app(Factory::class)))->submit($this->submission(), $this->mailjetConnection(),
            ProviderEmailCredential::mailjet('credential.mailjet', 5, 'synthetic-api-key', 'synthetic-secret-key'));
    }

    public function test_mailjet_client_rejection_and_server_uncertainty_do_not_retry(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('https://api.mailjet.com/v3.1/send')
            ->push(['ErrorMessage' => 'invalid sender'], 400)
            ->push(['ErrorMessage' => 'provider failure'], 503);
        $adapter = new MailjetEmailProviderAdapter(app(Factory::class));
        $credential = ProviderEmailCredential::mailjet('credential.mailjet', 6, 'synthetic-api-key', 'synthetic-secret-key');

        self::assertSame(ProviderEmailSubmissionState::Rejected,
            $adapter->submit($this->submission(), $this->mailjetConnection(), $credential)->state);
        self::assertSame(ProviderEmailSubmissionState::OutcomeUnknown,
            $adapter->submit($this->submission(), $this->mailjetConnection(), $credential)->state);
        self::assertCount(2, Http::recorded());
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

    public function test_zoho_email_logs_confirm_only_exact_attempt_and_recipient_delivery(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.zeptomail.eu/v1.1/email*' => Http::response([
            'status' => 'success',
            'metadata' => ['offset' => 0, 'count' => 1],
            'data' => ['logs' => [[
                'email_info' => [
                    'email_reference' => 'zoho-email-701',
                    'client_reference' => 'attempt-04d-1',
                    'to' => [['address' => 'person@example.test']],
                ],
                'email_delivery_details' => ['delivered' => [[
                    'recipient' => 'person@example.test', 'time' => '2026-12-20T07:00:00Z',
                ]]],
            ]]],
        ], 200)]);

        $result = (new ZohoCpaasEmailEvidenceAdapter(app(Factory::class)))->inquire(
            new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $this->zohoEvidenceConnection(),
            new ProviderEmailEvidenceCredential('credential.zoho.logs', 5, 'synthetic-oauth-token'),
        );

        self::assertSame(ProviderEmailEvidenceState::ConfirmedDelivered, $result->state);
        self::assertSame('attempt-04d-1', $result->attemptReference);
        self::assertSame('zoho-email-701', $result->providerReference);
        $request = Http::recorded()->first()[0];
        self::assertSame('GET', $request->method());
        self::assertTrue($request->hasHeader('Authorization', 'Zoho-oauthtoken synthetic-oauth-token'));
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        self::assertSame(['client_reference' => 'attempt-04d-1', 'offset' => '0', 'limit' => '50'], $query);
        self::assertStringNotContainsString('person@example.test', print_r($result, true));
    }

    public function test_delivery_requires_returned_attempt_and_nonblank_event_time(): void
    {
        Http::preventStrayRequests();
        $sequence = Http::fakeSequence('https://api.zeptomail.eu/v1.1/email*');
        $info = ['email_reference' => 'zoho-email-701', 'to' => [['address' => 'person@example.test']]];
        foreach (['2026-12-20T07:00:00Z', ' '] as $time) {
            $sequence->push(['status' => 'success', 'data' => ['logs' => [[
                'email_info' => $info,
                'email_delivery_details' => ['delivered' => [[
                    'recipient' => 'person@example.test', 'time' => $time,
                ]]],
            ]]]], 200);
            $info['client_reference'] = 'attempt-04d-1';
        }

        $adapter = new ZohoCpaasEmailEvidenceAdapter(app(Factory::class));
        $inquiry = new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test');
        $credential = new ProviderEmailEvidenceCredential('credential.zoho.logs', 5, 'synthetic-oauth-token');
        for ($i = 0; $i < 2; $i++) {
            $result = $adapter->inquire($inquiry, $this->zohoEvidenceConnection(), $credential);
            self::assertSame(ProviderEmailEvidenceState::OutcomeUnknown, $result->state);
        }
        Http::assertSentCount(2);
    }

    public function test_zoho_email_logs_keep_missing_mismatched_and_ambiguous_evidence_unresolved(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('https://api.zeptomail.eu/v1.1/email*')
            ->push(['status' => 'success', 'data' => ['logs' => []]], 200)
            ->push([
                'status' => 'success',
                'data' => [
                    'logs' => [[
                        'email_info' => [
                            'email_reference' => 'zoho-email-other',
                            'client_reference' => 'attempt-other',
                            'to' => [['address' => 'person@example.test']],
                        ],
                        'email_delivery_details' => ['delivered' => [[
                            'recipient' => 'person@example.test', 'time' => '2026-12-20T07:00:00Z',
                        ]]],
                    ]],
                ],
            ], 200)
            ->push(['status' => 'success', 'data' => ['logs' => [[], []]]], 200);
        $adapter = new ZohoCpaasEmailEvidenceAdapter(app(Factory::class));
        $connection = $this->zohoEvidenceConnection();
        $credential = new ProviderEmailEvidenceCredential('credential.zoho.logs', 5, 'synthetic-oauth-token');

        $missing = $adapter->inquire(new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $connection, $credential);
        $mismatched = $adapter->inquire(new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $connection, $credential);
        $ambiguous = $adapter->inquire(new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $connection, $credential);

        self::assertSame(ProviderEmailEvidenceState::OutcomeUnknown, $missing->state);
        self::assertSame(ProviderEmailEvidenceState::OutcomeUnknown, $mismatched->state);
        self::assertSame(ProviderEmailEvidenceState::ConflictingEvidence, $ambiguous->state);
        self::assertSame(['attempt-04d-1', 'attempt-04d-1', 'attempt-04d-1'], [
            $missing->attemptReference, $mismatched->attemptReference, $ambiguous->attemptReference,
        ]);
        self::assertCount(3, Http::recorded());
    }

    public function test_confirmed_non_delivery_evidence_requires_an_exact_provider_reference(): void
    {
        $result = new ProviderEmailEvidenceResult(
            'attempt-04d-1', ProviderEmailEvidenceState::ConfirmedNonDelivery, 'provider-bounce-04d-1');

        self::assertSame(ProviderEmailEvidenceState::ConfirmedNonDelivery, $result->state);

        $this->expectException(\InvalidArgumentException::class);
        new ProviderEmailEvidenceResult('attempt-04d-1', ProviderEmailEvidenceState::ConfirmedNonDelivery);
    }

    public function test_provider_email_evidence_result_requires_a_valid_attempt_reference(): void
    {
        $result = new ProviderEmailEvidenceResult('attempt-04d-1', ProviderEmailEvidenceState::OutcomeUnknown);

        self::assertSame('attempt-04d-1', $result->attemptReference);

        $this->expectException(\InvalidArgumentException::class);
        new ProviderEmailEvidenceResult('', ProviderEmailEvidenceState::OutcomeUnknown);
    }

    public function test_zoho_email_logs_keep_provider_failures_uncertain_and_do_not_retry(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('https://api.zeptomail.eu/v1.1/email*')
            ->push(['error' => 'unavailable'], 503);
        $adapter = new ZohoCpaasEmailEvidenceAdapter(app(Factory::class));
        $connection = $this->zohoEvidenceConnection();
        $credential = new ProviderEmailEvidenceCredential('credential.zoho.logs', 5, 'synthetic-oauth-token');

        self::assertSame(ProviderEmailEvidenceState::OutcomeUnknown, $adapter->inquire(
            new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'), $connection, $credential)->state);
        self::assertCount(1, Http::recorded());
    }

    public function test_zoho_email_logs_keep_connection_failure_uncertain(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.zeptomail.eu/v1.1/email*' => Http::failedConnection()]);

        $result = (new ZohoCpaasEmailEvidenceAdapter(app(Factory::class)))->inquire(
            new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $this->zohoEvidenceConnection(),
            new ProviderEmailEvidenceCredential('credential.zoho.logs', 5, 'synthetic-oauth-token'),
        );

        self::assertSame(ProviderEmailEvidenceState::OutcomeUnknown, $result->state);
        self::assertSame('attempt-04d-1', $result->attemptReference);
        self::assertNull($result->providerReference);
        self::assertCount(1, Http::recorded());
    }

    public function test_zoho_email_logs_reject_stale_credential_generation_before_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $this->expectException(\InvalidArgumentException::class);
        (new ZohoCpaasEmailEvidenceAdapter(app(Factory::class)))->inquire(
            new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $this->zohoEvidenceConnection(),
            new ProviderEmailEvidenceCredential('credential.zoho.logs', 4, 'synthetic-oauth-token'),
        );
    }

    public function test_zoho_email_logs_do_not_confirm_wrong_recipient_and_keep_oauth_secret_private(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.zeptomail.eu/v1.1/email*' => Http::response([
            'status' => 'success',
            'data' => ['logs' => [[
                'email_info' => [
                    'email_reference' => 'zoho-email-702',
                    'client_reference' => 'attempt-04d-1',
                    'to' => [['address' => 'someone-else@example.test']],
                ],
                'email_delivery_details' => ['delivered' => [[
                    'recipient' => 'someone-else@example.test', 'time' => '2026-12-20T07:00:00Z',
                ]]],
            ]]],
        ], 200)]);
        $credential = new ProviderEmailEvidenceCredential('credential.zoho.logs', 5, 'private-oauth-token');

        $result = (new ZohoCpaasEmailEvidenceAdapter(app(Factory::class)))->inquire(
            new ProviderEmailEvidenceInquiry('attempt-04d-1', 'person@example.test'),
            $this->zohoEvidenceConnection(),
            $credential,
        );

        self::assertSame(ProviderEmailEvidenceState::OutcomeUnknown, $result->state);
        self::assertNull($result->providerReference);
        self::assertStringNotContainsString('private-oauth-token', print_r($credential, true));
        $this->expectException(\LogicException::class);
        serialize($credential);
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

    private function mailjetConnection(): ProviderEmailConnection
    {
        return new ProviderEmailConnection(MailjetEmailProviderAdapter::IDENTITY, 1,
            'a65f2537-1e3e-45f8-a488-90e9d391ae19', 7, 'credential.mailjet', 6,
            new MailjetEmailConnectionSettings);
    }

    private function zohoEvidenceConnection(): ProviderEmailEvidenceConnection
    {
        return new ProviderEmailEvidenceConnection(ZohoCpaasEmailProviderAdapter::IDENTITY, 1,
            'a65f2537-1e3e-45f8-a488-90e9d391ae18', 7, 'credential.zoho.logs', 5,
            ZohoCpaasDataCenter::Europe);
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
