<?php

declare(strict_types=1);

namespace App\Application\Communication;

final readonly class SmtpEmailConnectionSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public SmtpEmailTlsMode $tlsMode,
        public int $timeoutSeconds = 10,
    ) {
        if (preg_match('/^(?=.{1,253}$)[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$/D', $host) !== 1
            || $port < 1 || $port > 65535 || $timeoutSeconds < 1 || $timeoutSeconds > 30) {
            throw new \InvalidArgumentException('SMTP Email connection settings are unavailable.');
        }
    }
}
