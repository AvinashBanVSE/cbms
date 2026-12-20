<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Bounded evidence result; provider payload, recipient address and credentials are not retained. */
final readonly class ProviderEmailEvidenceResult
{
    public function __construct(
        public string $attemptReference,
        public ProviderEmailEvidenceState $state,
        public ?string $providerReference = null,
        public ?int $transportStatus = null,
    ) {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $attemptReference) !== 1
            || ($providerReference !== null && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $providerReference) !== 1)
            || ($transportStatus !== null && ($transportStatus < 100 || $transportStatus > 599))) {
            throw new \InvalidArgumentException('Provider Email evidence result is unavailable.');
        }
        if (($state === ProviderEmailEvidenceState::ConfirmedDelivered) !== ($providerReference !== null)) {
            throw new \InvalidArgumentException('Confirmed Email evidence requires its exact provider reference.');
        }
    }
}
