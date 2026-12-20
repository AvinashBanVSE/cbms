<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** SMTP is only permitted with authenticated TLS. */
enum SmtpEmailTlsMode: string
{
    case StartTls = 'starttls';
    case ImplicitTls = 'implicit_tls';
}
