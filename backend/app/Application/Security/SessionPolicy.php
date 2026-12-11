<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;

final readonly class SessionPolicy
{
    public function __construct(
        public int $web = 3,
        public int $desktop = 2,
        public int $mobile = 1,
        public int $overall = 6,
        public int $idleMinutes = 30,
        public int $absoluteMinutes = 720,
        public bool $mandatoryMfa = false,
        public int $recoveryMinutes = 5,
    ) {
        if (min($web, $desktop, $mobile, $overall, $idleMinutes, $absoluteMinutes, $recoveryMinutes) < 1 ||
            $absoluteMinutes < $idleMinutes) {
            throw new InvalidArgumentException('Invalid effective session policy.');
        }
    }
}
