<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Purpose-bound background identity for resolving one validated recovery-notice candidate only. */
final readonly class RecoveryNoticeSystemPrincipal
{
    public const IDENTITY = 'security.recovery_notice_resolver';

    public const CAPABILITY = 'resolve_candidate';

    private function __construct(
        public string $event,
        public string $contextKind,
        public CanonicalIdentifier $contextId,
        public int $policyVersion,
        public string $purpose,
        public CanonicalIdentifier $intentId,
        public CanonicalIdentifier $recipientAccount,
    ) {}

    public static function fromValidatedIntent(
        string $event,
        string $contextKind,
        CanonicalIdentifier $contextId,
        int $policyVersion,
        string $purpose,
        CanonicalIdentifier $intentId,
        CanonicalIdentifier $recipientAccount,
    ): self {
        if ($event !== RecoveryNoticePurposeContract::SOURCE_EVENT
            || ! in_array($contextKind, ['main', 'provider', 'customer'], true)
            || $policyVersion !== RecoveryNoticePurposeContract::VERSION
            || $purpose !== RecoveryNoticePurposeContract::PURPOSE) {
            throw new InvalidArgumentException('Recovery notice execution scope is unavailable.');
        }

        return new self($event, $contextKind, $contextId, $policyVersion, $purpose, $intentId, $recipientAccount);
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        return [self::CAPABILITY];
    }

    /** Candidate resolution does not authorize external dispatch. */
    public function allowsDispatch(): bool
    {
        return false;
    }

    /** @return list<string> */
    public function dataScope(): array
    {
        return ['recovery_intent_id', 'affected_account_id', 'verified_email_eligibility', 'fixed_message'];
    }
}
