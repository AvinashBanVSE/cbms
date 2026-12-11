<?php

declare(strict_types=1);

namespace App\Domain\AccountIdentity;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact non-serving account context; neither association nor designation confers authority. */
final readonly class AccountIdentity
{
    public function __construct(
        public CanonicalIdentifier $userId,
        public AccountContext $context,
        public CanonicalIdentifier $businessId,
        public string $userCode,
        public AccountState $state,
    ) {
        if (preg_match('/^[A-Z]{2}[0-9]{4}$/D', $userCode) !== 1) {
            throw new InvalidArgumentException('Invalid account identity.');
        }
    }
}
