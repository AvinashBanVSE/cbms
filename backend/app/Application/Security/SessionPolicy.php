<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;

final readonly class SessionPolicy
{
    public const int DEFAULT_WEB = 3;

    public const int DEFAULT_DESKTOP = 2;

    public const int DEFAULT_MOBILE = 1;

    public const int DEFAULT_OVERALL = 6;

    public const int DEFAULT_IDLE_MINUTES = 30;

    public const int DEFAULT_ABSOLUTE_MINUTES = 720;

    public function __construct(
        public int $web = self::DEFAULT_WEB,
        public int $desktop = self::DEFAULT_DESKTOP,
        public int $mobile = self::DEFAULT_MOBILE,
        public int $overall = self::DEFAULT_OVERALL,
        public int $idleMinutes = self::DEFAULT_IDLE_MINUTES,
        public int $absoluteMinutes = self::DEFAULT_ABSOLUTE_MINUTES,
        public bool $mandatoryMfa = false,
        public int $recoveryMinutes = 5,
        public bool $selfServiceRecovery = true,
        public bool $emailRecovery = true,
        public bool $smsRecovery = false,
        public bool $whatsAppRecovery = false,
        public int $accessTokenMinutes = 15,
    ) {
        if (min($web, $desktop, $mobile, $overall, $recoveryMinutes, $accessTokenMinutes) < 1) {
            throw new InvalidArgumentException('Invalid effective session policy.');
        }
        self::assertCompatibleDurations($idleMinutes, $absoluteMinutes);
    }

    /** An idle window cannot exceed the absolute lifetime of the same effective policy. */
    public static function assertCompatibleDurations(int $idleMinutes, int $absoluteMinutes): void
    {
        if ($idleMinutes < 1 || $absoluteMinutes < $idleMinutes) {
            throw new InvalidArgumentException('Invalid effective session policy.');
        }
    }

    public function allowsRecoveryChannel(RecoveryChannel $channel): bool
    {
        return $this->selfServiceRecovery && match ($channel) {
            RecoveryChannel::Email => $this->emailRecovery,
            RecoveryChannel::Sms => $this->smsRecovery,
            RecoveryChannel::WhatsApp => $this->whatsAppRecovery,
        };
    }
}
