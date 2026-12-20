<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Minimum transient binding required to check the provider result for one Email Attempt. */
final readonly class ProviderEmailEvidenceInquiry
{
    public function __construct(
        public string $attemptReference,
        public string $recipientAddress,
    ) {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $attemptReference) !== 1
            || ! filter_var($recipientAddress, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Provider Email evidence inquiry is unavailable.');
        }
    }
}
