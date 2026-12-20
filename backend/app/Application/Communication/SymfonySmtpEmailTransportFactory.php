<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

/** TLS-required Symfony SMTP transport with no debug logger and no DSN-embedded secret. */
final class SymfonySmtpEmailTransportFactory implements SmtpEmailTransportFactory
{
    public function create(SmtpEmailConnectionSettings $settings, ProviderEmailCredential $credential): TransportInterface
    {
        if ($credential->kind !== 'smtp') {
            throw new \InvalidArgumentException('SMTP Email credential is unavailable.');
        }
        $transport = new EsmtpTransport(
            $settings->host,
            $settings->port,
            $settings->tlsMode === SmtpEmailTlsMode::ImplicitTls,
        );
        if ($settings->tlsMode === SmtpEmailTlsMode::StartTls) {
            $transport->setAutoTls(true);
            $transport->setRequireTls(true);
        }
        $stream = $transport->getStream();
        if (! $stream instanceof SocketStream) {
            throw new \LogicException('SMTP transport socket is unavailable.');
        }
        $stream->setTimeout($settings->timeoutSeconds);
        $transport->setUsername((string) $credential->username());
        $transport->setPassword($credential->secret());

        return $transport;
    }
}
