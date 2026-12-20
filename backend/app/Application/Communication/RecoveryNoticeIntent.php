<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Non-sending, account-bound message candidate; verified destination is not dispatch authorization. */
final readonly class RecoveryNoticeIntent
{
    public function __construct(
        public string $intentId,
        public string $accountId,
        public string $deliveryId,
        public string $idempotencyKey,
        public RenderedMessage $message,
        public RecoveryNoticeSystemPrincipal $principal,
    ) {}
}
