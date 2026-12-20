<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Purpose-bound background identity for one exact Recovery Notice and its dispatch admission. */
final readonly class RecoveryNoticeSystemPrincipal
{
    public const IDENTITY = 'security.recovery_notice_resolver';

    public const CAPABILITY = 'resolve_candidate';

    public const DISPATCH_CAPABILITY = 'recovery_notice_dispatch';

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
        return [self::CAPABILITY, self::DISPATCH_CAPABILITY];
    }

    /** This is scoped authority only; provider and runtime qualification remain separate gates. */
    public function allowsDispatch(): bool
    {
        return $this->event === RecoveryNoticePurposeContract::SOURCE_EVENT
            && $this->policyVersion === RecoveryNoticePurposeContract::VERSION
            && $this->purpose === RecoveryNoticePurposeContract::PURPOSE
            && in_array(self::DISPATCH_CAPABILITY, $this->capabilities(), true);
    }

    /** @return list<string> */
    public function dataScope(): array
    {
        return ['recovery_intent_id', 'affected_account_id', 'verified_email_eligibility', 'fixed_message',
            'approved_purpose', 'qualified_email_route_version', 'connection_version', 'credential_generation'];
    }
}
