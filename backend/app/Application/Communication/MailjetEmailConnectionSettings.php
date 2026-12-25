<?php

declare(strict_types=1);

namespace App\Application\Communication;

final readonly class MailjetEmailConnectionSettings
{
    public function __construct(public int $timeoutSeconds = 10)
    {
        if ($timeoutSeconds < 1 || $timeoutSeconds > 30) {
            throw new \InvalidArgumentException('Mailjet Email connection settings are unavailable.');
        }
    }

    public function apiBaseUrl(): string
    {
        return 'https://api.mailjet.com/v3.1';
    }
}
