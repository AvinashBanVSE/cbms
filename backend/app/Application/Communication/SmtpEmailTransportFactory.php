<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Symfony\Component\Mailer\Transport\TransportInterface;

interface SmtpEmailTransportFactory
{
    public function create(SmtpEmailConnectionSettings $settings, ProviderEmailCredential $credential): TransportInterface;
}
