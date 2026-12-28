<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/** Read-only Zoho Email Logs adapter. It reports only exact-recipient delivery evidence. */
final readonly class ZohoCpaasEmailEvidenceAdapter implements ProviderEmailEvidenceAdapter
{
    public function __construct(private Factory $http) {}

    public function identity(): string
    {
        return ZohoCpaasEmailProviderAdapter::IDENTITY;
    }

    public function version(): int
    {
        return ZohoCpaasEmailProviderAdapter::VERSION;
    }

    public function inquire(
        ProviderEmailEvidenceInquiry $inquiry,
        ProviderEmailEvidenceConnection $connection,
        ProviderEmailEvidenceCredential $credential,
    ): ProviderEmailEvidenceResult {
        if ($connection->adapterIdentity !== $this->identity() || $connection->adapterVersion !== $this->version()
            || $credential->reference !== $connection->credentialReference
            || $credential->generation !== $connection->credentialGeneration) {
            throw new \InvalidArgumentException('Zoho CPaaS Email evidence connection or credential is unavailable.');
        }

        try {
            $response = $this->http
                ->baseUrl($connection->dataCenter->emailApiBaseUrl().'/v1.1')
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout($connection->timeoutSeconds)
                ->withHeaders(['Authorization' => 'Zoho-oauthtoken '.$credential->accessToken()])
                ->get('/email', [
                    'client_reference' => $inquiry->attemptReference,
                    'offset' => 0,
                    'limit' => 50,
                ]);
        } catch (ConnectionException) {
            return new ProviderEmailEvidenceResult($inquiry->attemptReference, ProviderEmailEvidenceState::OutcomeUnknown);
        }

        if (! $response->successful()) {
            return new ProviderEmailEvidenceResult($inquiry->attemptReference,
                ProviderEmailEvidenceState::OutcomeUnknown, transportStatus: $response->status());
        }

        $payload = $response->json();
        $logs = is_array($payload) && ($payload['status'] ?? null) === 'success'
            && is_array($payload['data'] ?? null) && is_array($payload['data']['logs'] ?? null)
            ? $payload['data']['logs'] : null;
        if ($logs === null || $logs === []) {
            return new ProviderEmailEvidenceResult($inquiry->attemptReference,
                ProviderEmailEvidenceState::OutcomeUnknown, transportStatus: $response->status());
        }
        if (count($logs) !== 1 || ! is_array($logs[0] ?? null)) {
            return new ProviderEmailEvidenceResult($inquiry->attemptReference,
                ProviderEmailEvidenceState::ConflictingEvidence, transportStatus: $response->status());
        }

        $log = $logs[0];
        $info = is_array($log['email_info'] ?? null) ? $log['email_info'] : [];
        $returnedAttempt = $info['client_reference'] ?? null;
        $providerReference = $info['email_reference'] ?? null;
        $to = $info['to'] ?? null;
        if ($returnedAttempt !== $inquiry->attemptReference
            || ! is_string($providerReference) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $providerReference) !== 1
            || ! is_array($to) || ! $this->containsAddress($to, $inquiry->recipientAddress)) {
            return new ProviderEmailEvidenceResult($inquiry->attemptReference,
                ProviderEmailEvidenceState::OutcomeUnknown, transportStatus: $response->status());
        }

        $delivery = is_array($log['email_delivery_details'] ?? null) ? $log['email_delivery_details'] : [];
        $delivered = $delivery['delivered'] ?? null;
        if (! is_array($delivered) || ! $this->containsRecipient($delivered, $inquiry->recipientAddress)) {
            return new ProviderEmailEvidenceResult($inquiry->attemptReference,
                ProviderEmailEvidenceState::OutcomeUnknown, transportStatus: $response->status());
        }

        return new ProviderEmailEvidenceResult($inquiry->attemptReference,
            ProviderEmailEvidenceState::ConfirmedDelivered, $providerReference, $response->status());
    }

    /** @param array<array-key,mixed> $addresses */
    private function containsAddress(array $addresses, string $expected): bool
    {
        foreach ($addresses as $address) {
            if (is_array($address) && ($address['address'] ?? null) === $expected) {
                return true;
            }
        }

        return false;
    }

    /** @param array<array-key,mixed> $events */
    private function containsRecipient(array $events, string $expected): bool
    {
        foreach ($events as $event) {
            if (is_array($event) && ($event['recipient'] ?? null) === $expected
                && is_string($event['time'] ?? null) && trim($event['time']) !== '') {
                return true;
            }
        }

        return false;
    }
}
