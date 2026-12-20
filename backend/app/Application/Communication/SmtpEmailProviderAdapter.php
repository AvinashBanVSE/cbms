<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Generic SMTP adapter. A successful SMTP transaction means accepted by that server, not delivered. */
final readonly class SmtpEmailProviderAdapter implements ProviderEmailAdapter
{
    public const IDENTITY = 'provider.generic_smtp';

    public const VERSION = 1;

    public function __construct(private SmtpEmailTransportFactory $transports) {}

    public function identity(): string
    {
        return self::IDENTITY;
    }

    public function version(): int
    {
        return self::VERSION;
    }

    public function submit(
        ProviderEmailSubmission $submission,
        ProviderEmailConnection $connection,
        ProviderEmailCredential $credential,
    ): ProviderEmailSubmissionResult {
        if ($connection->adapterIdentity !== self::IDENTITY || $connection->adapterVersion !== self::VERSION
            || ! $connection->settings instanceof SmtpEmailConnectionSettings
            || $credential->reference !== $connection->credentialReference
            || $credential->generation !== $connection->credentialGeneration || $credential->kind !== 'smtp') {
            throw new \InvalidArgumentException('SMTP Email connection or credential is unavailable.');
        }

        $email = (new Email)
            ->from(new Address($submission->senderAddress, $submission->senderName))
            ->to(new Address($submission->recipientAddress, $submission->recipientName))
            ->subject($submission->subject)
            ->text($submission->plainTextBody);

        try {
            $this->transports->create($connection->settings, $credential)->send($email);
        } catch (TransportExceptionInterface) {
            // A transport exception can happen after DATA reached the server. It is never proof of non-delivery.
            return new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown);
        }

        return new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation);
    }
}
