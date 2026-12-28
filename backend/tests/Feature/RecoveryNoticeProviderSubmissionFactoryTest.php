<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\MailjetEmailConnectionSettings;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\RecoveryNoticeProviderSender;
use App\Application\Communication\RecoveryNoticeProviderSubmissionFactory;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Application\Communication\RenderedMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RecoveryNoticeProviderSubmissionFactoryTest extends TestCase
{
    public function test_factory_binds_exact_sender_and_rendered_recovery_contract(): void
    {
        $submission = (new RecoveryNoticeProviderSubmissionFactory)->create(
            'attempt-04d-1',
            'delivery-04d-1',
            $this->sender(),
            'person@example.test',
            'Account Holder',
            $this->message(),
        );

        self::assertSame('sender@example.test', $submission->senderAddress);
        self::assertSame('CBMS Security', $submission->senderName);
        self::assertSame('Administrative recovery completed', $submission->subject);
        self::assertSame(RecoveryNoticePurposeContract::CONTENT, $submission->plainTextBody);
    }

    public function test_factory_rejects_a_message_with_changed_contract_or_content(): void
    {
        $this->expectExceptionMessage('Recovery Notice message binding is unavailable.');

        (new RecoveryNoticeProviderSubmissionFactory)->create(
            'attempt-04d-1',
            'delivery-04d-1',
            $this->sender(),
            'person@example.test',
            '',
            new RenderedMessage(
                RecoveryNoticePurposeContract::IDENTITY,
                RecoveryNoticePurposeContract::VERSION,
                RecoveryNoticePurposeContract::CHANNEL,
                RecoveryNoticePurposeContract::PURPOSE,
                RecoveryNoticePurposeContract::LANGUAGE,
                'plain_text',
                'caller-controlled subject and body',
            ),
        );
    }

    public function test_factory_rejects_a_message_with_a_different_channel_or_purpose(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new RecoveryNoticeProviderSubmissionFactory)->create(
            'attempt-04d-1',
            'delivery-04d-1',
            $this->sender(),
            'person@example.test',
            '',
            new RenderedMessage(
                RecoveryNoticePurposeContract::IDENTITY,
                RecoveryNoticePurposeContract::VERSION,
                'sms',
                'other.purpose',
                RecoveryNoticePurposeContract::LANGUAGE,
                'plain_text',
                RecoveryNoticePurposeContract::CONTENT,
            ),
        );
    }

    private function sender(): RecoveryNoticeProviderSender
    {
        return new RecoveryNoticeProviderSender(
            new ProviderEmailConnection(
                'mailjet',
                1,
                '11111111-1111-4111-8111-111111111111',
                2,
                'credential.mailjet',
                4,
                new MailjetEmailConnectionSettings,
            ),
            'sender.recovery',
            'brand.cbms',
            RecoveryNoticePurposeContract::IDENTITY,
            RecoveryNoticePurposeContract::VERSION,
            'sender@example.test',
            'CBMS Security',
            'Administrative recovery completed',
        );
    }

    private function message(): RenderedMessage
    {
        return new RenderedMessage(
            RecoveryNoticePurposeContract::IDENTITY,
            RecoveryNoticePurposeContract::VERSION,
            RecoveryNoticePurposeContract::CHANNEL,
            RecoveryNoticePurposeContract::PURPOSE,
            RecoveryNoticePurposeContract::LANGUAGE,
            'plain_text',
            RecoveryNoticePurposeContract::CONTENT,
        );
    }
}
