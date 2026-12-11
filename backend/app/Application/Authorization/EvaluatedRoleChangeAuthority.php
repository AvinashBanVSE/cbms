<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/**
 * Binds GF-03B owning writers to GF-03C. The owning operation must supply its independent
 * safeguards, including exact impact, approval, lockout and audit. No default binding serves it.
 */
final readonly class EvaluatedRoleChangeAuthority implements RoleChangeAuthority
{
    public function __construct(
        private CentralAuthorization $authorization,
        private TrustedContext $actor,
        private CanonicalIdentifier $session,
        #[SensitiveParameter] private string $secret,
        private RoleChangeAuthority $safeguards,
    ) {}

    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void
    {
        $this->authorization->business($this->actor, $this->session, $this->secret, $operation, $owner->id);
        $added = array_values(array_diff($after, $before));
        if ($added !== []) {
            $this->authorization->grantCeiling($this->actor, $this->session, $this->secret, $owner->id, $added);
        }
        $this->safeguards->assertCurrent($operation, $owner, $record, $before, $after, $affectedAccounts);
    }
}
