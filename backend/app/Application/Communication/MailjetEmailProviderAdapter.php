<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/** Mailjet v3.1 provider-neutral Email adapter; acceptance is not delivery and no retry is performed. */
final readonly class MailjetEmailProviderAdapter implements ProviderEmailAdapter
{
    public const IDENTITY = 'provider.mailjet_email';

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
            || ! $connection->settings instanceof MailjetEmailConnectionSettings
            || $credential->reference !== $connection->credentialReference
            || $credential->generation !== $connection->credentialGeneration
            || $credential->kind !== 'mailjet_api' || $credential->username() === null) {
            throw new \InvalidArgumentException('Mailjet Email connection or credential is unavailable.');
        }

        try {
            $response = $this->http
                ->baseUrl($connection->settings->apiBaseUrl())
                ->acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout($connection->settings->timeoutSeconds)
                ->withBasicAuth($credential->username(), $credential->secret())
                ->post('/send', [
                    'Messages' => [[
                        'From' => ['Email' => $submission->senderAddress, 'Name' => $submission->senderName],
                        'To' => [['Email' => $submission->recipientAddress, 'Name' => $submission->recipientName]],
                        'Subject' => $submission->subject,
                        'TextPart' => $submission->plainTextBody,
                        'CustomID' => $submission->attemptReference,
                    ]],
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

        return new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown, $response->status());
    }
}
