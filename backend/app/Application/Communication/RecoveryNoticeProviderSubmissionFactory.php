<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * Composes the provider payload only from the exact protected Recovery Notice
 * sender projection and its fixed rendered message contract.
 */
final class RecoveryNoticeProviderSubmissionFactory
{
    public function create(
        string $attemptReference,
        string $idempotencyKey,
        RecoveryNoticeProviderSender $sender,
        string $recipientAddress,
        string $recipientName,
        RenderedMessage $message,
    ): ProviderEmailSubmission {
        $this->assertMessage($sender, $message);

        return new ProviderEmailSubmission(
            $attemptReference,
            $idempotencyKey,
            $sender->address,
            $sender->name,
            $recipientAddress,
            $recipientName,
            $sender->subject,
            $message->content,
        );
    }

    private function assertMessage(RecoveryNoticeProviderSender $sender, RenderedMessage $message): void
    {
        if ($sender->templateIdentity !== $message->templateIdentity
            || $sender->templateVersion !== $message->templateVersion
            || $message->templateIdentity !== RecoveryNoticePurposeContract::IDENTITY
            || $message->templateVersion !== RecoveryNoticePurposeContract::VERSION
            || $message->channel !== RecoveryNoticePurposeContract::CHANNEL
            || $message->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $message->language !== RecoveryNoticePurposeContract::LANGUAGE
            || $message->contentFormat !== 'plain_text'
            || $message->content !== RecoveryNoticePurposeContract::CONTENT) {
            throw new InvalidArgumentException('Recovery Notice message binding is unavailable.');
        }
    }
}
