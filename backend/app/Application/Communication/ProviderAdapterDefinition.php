<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Immutable code-owned description of an adapter; it contains no endpoint or tenant secret. */
final readonly class ProviderAdapterDefinition
{
    /** @var non-empty-array<string,non-empty-list<ProviderAdapterCapability>> */
    public array $channelCapabilities;

    /** @var list<array{channel:string,purpose:string}> */
    public array $externalRegistrationNotApplicableFor;

    /**
     * @param  array<array-key,mixed>  $channelCapabilities  Exact capabilities for each supported provider-backed channel.
     * @param  array<array-key,mixed>  $externalRegistrationNotApplicableFor  Exact code-owned channel/purpose exceptions.
     */
    public function __construct(
        public string $identity,
        public int $version,
        array $channelCapabilities,
        public ?ChannelQualificationProbe $qualificationProbe = null,
        public ?ProviderConfigurationQualificationProbe $configurationQualificationProbe = null,
        array $externalRegistrationNotApplicableFor = [],
        public ?ProviderEmailAdapter $emailAdapter = null,
        public ?ProviderEmailEvidenceAdapter $emailEvidenceAdapter = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $identity) !== 1 || $version < 1
            || $channelCapabilities === []) {
            throw new InvalidArgumentException('Invalid provider adapter definition.');
        }
        foreach ($channelCapabilities as $channel => $capabilities) {
            if (! is_string($channel) || ProviderChannel::tryFrom($channel) === null
                || ! is_array($capabilities) || ! array_is_list($capabilities) || $capabilities === []) {
                throw new InvalidArgumentException('Invalid provider adapter definition.');
            }
            foreach ($capabilities as $capability) {
                if (! $capability instanceof ProviderAdapterCapability) {
                    throw new InvalidArgumentException('Invalid provider adapter definition.');
                }
            }
            if (count(array_unique($capabilities, SORT_REGULAR)) !== count($capabilities)) {
                throw new InvalidArgumentException('Invalid provider adapter definition.');
            }
        }
        /** @var non-empty-array<string,non-empty-list<ProviderAdapterCapability>> $channelCapabilities */
        $this->channelCapabilities = $channelCapabilities;
        if ($emailAdapter !== null && (! $this->supports(ProviderChannel::Email, ProviderAdapterCapability::Dispatch)
            || $emailAdapter->identity() !== $identity || $emailAdapter->version() !== $version)) {
            throw new InvalidArgumentException('Provider adapter implementation must match its Email registration.');
        }
        if ($emailEvidenceAdapter !== null && (! $this->supports(ProviderChannel::Email, ProviderAdapterCapability::StatusInquiry)
            || $emailEvidenceAdapter->identity() !== $identity || $emailEvidenceAdapter->version() !== $version)) {
            throw new InvalidArgumentException('Provider evidence implementation must match its Email registration.');
        }
        if (! array_is_list($externalRegistrationNotApplicableFor)) {
            throw new InvalidArgumentException('Invalid provider adapter registration applicability.');
        }
        /** @var array<string,array{channel:string,purpose:string}> $registrationPairs */
        $registrationPairs = [];
        foreach ($externalRegistrationNotApplicableFor as $applicability) {
            if (! is_array($applicability)) {
                throw new InvalidArgumentException('Invalid provider adapter registration applicability.');
            }
            $keys = array_keys($applicability);
            sort($keys);
            $channelValue = $applicability['channel'] ?? null;
            $purposeValue = $applicability['purpose'] ?? null;
            if ($keys !== ['channel', 'purpose'] || ! is_string($channelValue) || ! is_string($purposeValue)) {
                throw new InvalidArgumentException('Invalid provider adapter registration applicability.');
            }
            $channel = ProviderChannel::tryFrom($channelValue);
            if ($channel === null || ! $this->supports($channel, ProviderAdapterCapability::Dispatch)
                || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purposeValue) !== 1) {
                throw new InvalidArgumentException('Invalid provider adapter registration applicability.');
            }
            $key = $channel->value.'|'.$purposeValue;
            if (isset($registrationPairs[$key])) {
                throw new InvalidArgumentException('Duplicate provider adapter registration applicability.');
            }
            $registrationPairs[$key] = ['channel' => $channel->value, 'purpose' => $purposeValue];
        }
        $registrationPairs = array_values($registrationPairs);
        usort($registrationPairs, static function (array $left, array $right): int {
            return [$left['channel'], $left['purpose']] <=> [$right['channel'], $right['purpose']];
        });
        $this->externalRegistrationNotApplicableFor = $registrationPairs;
    }

    public function supports(ProviderChannel $channel, ProviderAdapterCapability $capability): bool
    {
        return in_array($capability, $this->channelCapabilities[$channel->value] ?? [], true);
    }

    public function externalRegistrationIsNotApplicable(ProviderChannel $channel, string $purpose): bool
    {
        foreach ($this->externalRegistrationNotApplicableFor as $applicability) {
            if ($applicability['channel'] === $channel->value && $applicability['purpose'] === $purpose) {
                return true;
            }
        }

        return false;
    }

    /** @return array{identity: string, version: int, channel_capabilities: array<string,list<string>>, external_registration_not_applicable_for:list<array{channel:string,purpose:string}>} */
    public function snapshot(): array
    {
        $capabilities = [];
        foreach ($this->channelCapabilities as $channel => $registered) {
            $capabilities[$channel] = array_map(static fn (ProviderAdapterCapability $capability): string => $capability->value, $registered);
        }

        return [
            'identity' => $this->identity,
            'version' => $this->version,
            'channel_capabilities' => $capabilities,
            'external_registration_not_applicable_for' => $this->externalRegistrationNotApplicableFor,
        ];
    }
}
