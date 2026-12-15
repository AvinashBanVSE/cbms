<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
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
        private ?AuthorityChangeGuard $delegationEvidence = null,
    ) {}

    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void
    {
        SecurityChangeFence::assertHeld();
        $delegation = $this->authorization->roleChange($this->actor, $this->session, $this->secret, $operation, $owner, $before, $after);
        if ($delegation !== null) {
            $evidence = $this->delegationEvidence ?? throw new \InvalidArgumentException('Delegated action requires owning audit evidence.');
            $context = ['record' => $record->value, 'governor' => $owner->id->value, 'affected_accounts' => $affectedAccounts];
            $evidence->verify($operation, $this->actor->account, [...$context, 'permissions' => $before],
                [...$context, 'permissions' => $after, 'delegation' => $delegation], 'Bounded administrative Delegation');
        }
        $this->safeguards->assertCurrent($operation, $owner, $record, $before, $after, $affectedAccounts);
    }
}
