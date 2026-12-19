<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Fixed developer-owned capability for the Owner-approved recovery notice. */
final class RecoveryNoticePurposeContract
{
    public const IDENTITY = 'security.recovery_notice';

    public const PURPOSE = 'security.recovery_notice';

    public const VERSION = 1;

    public const CHANNEL = 'email';

    public const LANGUAGE = 'en';

    public const CONTENT = 'Administrative recovery was completed for your account.';

    public static function register(MessageTemplateContractRegistry $registry): void
    {
        $registry->register(new MessageTemplateContract(self::IDENTITY, self::VERSION, self::PURPOSE,
            self::CHANNEL, self::LANGUAGE, true, 'plain_text', [], 256));
    }

    public static function assertSource(string $identity, string $source): void
    {
        if ($identity === self::IDENTITY && $source !== self::CONTENT) {
            throw new InvalidArgumentException('Recovery notice content violates its protected purpose contract.');
        }
    }
}
