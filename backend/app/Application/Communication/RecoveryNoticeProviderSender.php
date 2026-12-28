<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * Non-secret sender projection for the protected Recovery Notice purpose.
 * Every display value remains bound to persisted sender, brand and template
 * references; the provider worker never accepts a caller-supplied fallback.
 */
final readonly class RecoveryNoticeProviderSender
{
    public function __construct(
        public ProviderEmailConnection $connection,
        public string $senderReference,
        public string $brandReference,
        public string $templateIdentity,
        public int $templateVersion,
        public string $address,
        public string $name,
        public string $subject,
    ) {
        if (! self::reference($senderReference) || ! self::reference($brandReference)
            || $templateIdentity !== RecoveryNoticePurposeContract::IDENTITY
            || $templateVersion !== RecoveryNoticePurposeContract::VERSION
            || ! EmailEndpointValidator::accepts($address)
            || $name === '' || $name !== trim($name) || strlen($name) > 150
            || preg_match('/[\r\n\x00]/', $name) === 1
            || trim($subject) === '' || strlen($subject) > 998
            || preg_match('/[\r\n\x00]/', $subject) === 1) {
            throw new InvalidArgumentException('Recovery Notice sender configuration is unavailable.');
        }
    }

    private static function reference(string $value): bool
    {
        return preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $value) === 1;
    }
}
