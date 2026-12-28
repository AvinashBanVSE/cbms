<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\MailjetEmailConnectionSettings;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\RecoveryNoticeProviderSender;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RecoveryNoticeProviderSenderTest extends TestCase
{
    public function test_sender_projection_requires_exact_purpose_and_provenance_references(): void
    {
        $sender = new RecoveryNoticeProviderSender(
            new ProviderEmailConnection('mailjet', 1, '11111111-1111-4111-8111-111111111111', 2,
                'credential.mailjet', 4, new MailjetEmailConnectionSettings()),
            'sender.recovery', 'brand.cbms', 'security.recovery_notice', 1,
            'sender@example.test', 'CBMS Security', 'Administrative recovery completed',
        );

        self::assertSame('sender@example.test', $sender->address);
        self::assertSame('brand.cbms', $sender->brandReference);
    }

    public function test_sender_projection_rejects_header_delimiters_and_wrong_template(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RecoveryNoticeProviderSender(
            new ProviderEmailConnection('mailjet', 1, '11111111-1111-4111-8111-111111111111', 2,
                'credential.mailjet', 4, new MailjetEmailConnectionSettings()),
            'sender.recovery', 'brand.cbms', 'other.template', 1,
            'sender@example.test', "CBMS\nSecurity", 'Administrative recovery completed',
        );
    }
}
