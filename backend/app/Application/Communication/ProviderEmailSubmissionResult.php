<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Safe transport result; response bodies and credentials are never retained. */
final readonly class ProviderEmailSubmissionResult
{
    public function __construct(
        public ProviderEmailSubmissionState $state,
        public ?int $transportStatus = null,
    ) {
        if ($transportStatus !== null && ($transportStatus < 100 || $transportStatus > 599)) {
            throw new \InvalidArgumentException('Invalid provider transport status.');
        }
    }
}
