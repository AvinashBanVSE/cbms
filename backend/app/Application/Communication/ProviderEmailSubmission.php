<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Symfony\Component\Mime\Address;

/** Exact single-recipient, plain-text payload prepared by the authorized communication layer. */
final readonly class ProviderEmailSubmission
{
    public function __construct(
        public string $attemptReference,
        public string $idempotencyKey,
        public string $senderAddress,
        public string $senderName,
        public string $recipientAddress,
        public string $recipientName,
        public string $subject,
        public string $plainTextBody,
    ) {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $attemptReference) !== 1
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,99}$/D', $idempotencyKey) !== 1
            || ! EmailEndpointValidator::accepts($senderAddress)
            || ! EmailEndpointValidator::accepts($recipientAddress)
            || trim($subject) === '' || strlen($subject) > 998 || strlen($plainTextBody) > 100_000
            || preg_match('/[\r\n\x00]/', $senderName) !== 0
            || preg_match('/[\r\n\x00]/', $recipientName) !== 0
            || preg_match('/[\r\n\x00]/', $subject) !== 0
            || preg_match('/[\x00]/', $plainTextBody) === 1) {
            throw new \InvalidArgumentException('Provider Email submission is unavailable.');
        }
        new Address($senderAddress, $senderName);
        new Address($recipientAddress, $recipientName);
    }
}
