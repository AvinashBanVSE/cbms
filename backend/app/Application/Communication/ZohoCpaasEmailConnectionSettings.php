<?php

declare(strict_types=1);

namespace App\Application\Communication;

final readonly class ZohoCpaasEmailConnectionSettings
{
    public function __construct(
        public ZohoCpaasDataCenter $dataCenter,
        public int $timeoutSeconds = 10,
    ) {
        if ($timeoutSeconds < 1 || $timeoutSeconds > 30) {
            throw new \InvalidArgumentException('Zoho CPaaS Email connection settings are unavailable.');
        }
    }
}
