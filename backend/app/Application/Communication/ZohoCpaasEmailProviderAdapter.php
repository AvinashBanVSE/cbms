<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/** First-party Zoho CPaaS transactional Email API adapter; no retry and no delivery inference. */
final readonly class ZohoCpaasEmailProviderAdapter implements ProviderEmailAdapter
{
    public const IDENTITY = 'provider.zoho_cpaas_email';

    public const VERSION = 1;

    public function __construct(private Factory $http) {}

    public function identity(): string
    {
        return self::IDENTITY;
    }

    public function version(): int
    {
        return self::VERSION;
    }

    public function submit(
        ProviderEmailSubmission $submission,
        ProviderEmailConnection $connection,
        ProviderEmailCredential $credential,
    ): ProviderEmailSubmissionResult {
        if ($connection->adapterIdentity !== self::IDENTITY || $connection->adapterVersion !== self::VERSION
            || ! $connection->settings instanceof ZohoCpaasEmailConnectionSettings
            || $credential->reference !== $connection->credentialReference
            || $credential->generation !== $connection->credentialGeneration || $credential->kind !== 'zoho_cpaas_api_key') {
            throw new \InvalidArgumentException('Zoho CPaaS Email connection or credential is unavailable.');
        }

        try {
            $response = $this->http
                ->baseUrl($connection->settings->dataCenter->emailApiBaseUrl())
                ->acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout($connection->settings->timeoutSeconds)
                ->withHeaders(['Authorization' => 'Zoho-enczapikey '.$credential->secret()])
                ->post('/v1.1/email', [
                    'from' => ['address' => $submission->senderAddress, 'name' => $submission->senderName],
                    'to' => [['email_address' => [
                        'address' => $submission->recipientAddress,
                        'name' => $submission->recipientName,
                    ]]],
                    'subject' => $submission->subject,
                    'textbody' => $submission->plainTextBody,
                    'track_clicks' => false,
                    'track_opens' => false,
                    'client_reference' => $submission->attemptReference,
                    'idempotency_key' => $submission->idempotencyKey,
                ]);
        } catch (ConnectionException) {
            return new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown);
        }

        if ($response->successful()) {
            return new ProviderEmailSubmissionResult(
                ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation,
                $response->status(),
            );
        }
        if ($response->clientError()) {
            return new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::Rejected, $response->status());
        }

        // Redirects and server failures do not prove whether the provider accepted the request.
        return new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown, $response->status());
    }
}
