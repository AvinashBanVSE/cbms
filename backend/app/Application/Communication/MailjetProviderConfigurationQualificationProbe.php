<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/** Performs a bounded, read-only Mailjet account check; it never sends a message. */
final readonly class MailjetProviderConfigurationQualificationProbe implements ProviderConfigurationQualificationProbe
{
    public function __construct(
        private Factory $http,
        private ProviderEmailCredentialResolver $credentials,
    ) {}

    public function inspect(ProviderConfigurationQualificationRequest $request): ChannelQualificationObservation
    {
        $checkedAt = CarbonImmutable::now();
        if ($request->adapterIdentity !== MailjetEmailProviderAdapter::IDENTITY
            || $request->adapterVersion !== MailjetEmailProviderAdapter::VERSION
            || $request->channel !== ProviderChannel::Email
            || $request->emailConnection === null
            || $request->emailConnection->adapterIdentity !== MailjetEmailProviderAdapter::IDENTITY
            || $request->emailConnection->adapterVersion !== MailjetEmailProviderAdapter::VERSION
            || ! $request->emailConnection->settings instanceof MailjetEmailConnectionSettings) {
            throw new \InvalidArgumentException('Mailjet provider qualification connection is unavailable.');
        }

        $credential = $this->credentials->resolve($request->emailConnection);
        try {
            $response = $this->http
                ->baseUrl($request->emailConnection->settings->apiBaseUrl())
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout($request->emailConnection->settings->timeoutSeconds)
                ->withBasicAuth($credential->username() ?? '', $credential->secret())
                ->get('/REST/myprofile');
        } catch (ConnectionException) {
            return new ChannelQualificationObservation(
                'mailjet.profile', ChannelQualificationResult::Indeterminate,
                $checkedAt, $checkedAt->addMinutes(5), 'mailjet:profile:transport', null);
        }

        if ($response->successful()) {
            return new ChannelQualificationObservation(
                'mailjet.profile', ChannelQualificationResult::Qualified,
                $checkedAt, $checkedAt->addMinutes(15), 'mailjet:profile:'.$request->configuration->value,
                'mailjet:account-profile');
        }
        if (in_array($response->status(), [401, 403], true)) {
            return new ChannelQualificationObservation(
                'mailjet.profile', ChannelQualificationResult::NotQualified,
                $checkedAt, $checkedAt->addMinutes(5), 'mailjet:profile:rejected', null);
        }

        return new ChannelQualificationObservation(
            'mailjet.profile', ChannelQualificationResult::Indeterminate,
            $checkedAt, $checkedAt->addMinutes(5), 'mailjet:profile:provider-error', null);
    }
}
