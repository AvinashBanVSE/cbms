<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Provider-bound observation; it contains no response body or credential material. */
final readonly class ChannelQualificationObservation
{
    public function __construct(
        public string $method,
        public ChannelQualificationResult $result,
        public CarbonImmutable $checkedAt,
        public CarbonImmutable $recheckAt,
        public string $evidenceReference,
        public ?string $providerRightsReference = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,99}$/D', $method) !== 1
            || ! $recheckAt->isAfter($checkedAt)
            || preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_.:@/-]{0,199}$~D', $evidenceReference) !== 1
            || ($providerRightsReference !== null
                && preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_.:@/-]{0,199}$~D', $providerRightsReference) !== 1)) {
            throw new InvalidArgumentException('Invalid channel qualification observation.');
        }
    }
}
