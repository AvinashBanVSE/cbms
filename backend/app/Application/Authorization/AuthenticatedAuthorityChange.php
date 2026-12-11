<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use SensitiveParameter;

/** Wires authority governance to the central evaluator and an independently qualified owning guard. */
final readonly class AuthenticatedAuthorityChange implements AuthorityChangeGuard
{
    public function __construct(
        private CentralAuthorization $evaluator,
        private TrustedContext $actor,
        private CanonicalIdentifier $session,
        #[SensitiveParameter] private string $secret,
        private RoleOwner $governor,
        private AuthorityChangeGuard $safeguards,
        private AuthorityScope $scopes = new AuthorityScope,
    ) {}

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        if ($actor?->value !== $this->actor->account->value
            || str_ends_with($operation, '.clock') || str_ends_with($operation, '.terminate')) {
            throw new InvalidArgumentException('Authority governance actor unavailable.');
        }
        $context = $after['governor_id'] ?? $after['issuer_context_id'] ?? null;
        if ($operation === 'delegation.relinquish') {
            if (($after['recipient_id'] ?? null) !== $actor->value) {
                throw new InvalidArgumentException('Only the exact recipient may relinquish.');
            }
            $this->evaluator->assertAuthenticated($this->actor, $this->session, $this->secret);
        } elseif ($context !== $this->governor->id->value) {
            throw new InvalidArgumentException('Authority governance context unavailable.');
        } elseif (str_starts_with($operation, 'deny.') || str_starts_with($operation, 'exception.')) {
            $permission = $after['permission_id'] ?? null;
            if (! is_string($permission)) {
                throw new InvalidArgumentException('Restriction governance requires a Permission.');
            }
            $key = str_starts_with($operation, 'deny.') ? 'restrictions.denies_manage' : 'restrictions.exceptions_manage';
            $targets = [$this->governor->id->value];
            foreach ([$before, $after] as $snapshot) {
                $anchor = $snapshot['anchor_id'] ?? null;
                if (($snapshot['selector'] ?? null) === 'Dynamic' && is_string($anchor)) {
                    $this->evaluator->assertDynamicRestriction($this->actor, $this->session, $this->secret, CanonicalIdentifier::fromString($anchor));
                }
                $targets = [...$targets, ...$this->affectedTargets($snapshot)];
            }
            $sources = [];
            foreach (array_unique($targets) as $target) {
                $owner = $this->scopes->resolve(CanonicalIdentifier::fromString($target));
                $sources[] = $this->evaluator->roleChange($this->actor, $this->session, $this->secret, $key, $owner, [$permission], [$permission]);
            }
            if (count(array_unique($sources)) > 1) {
                throw new InvalidArgumentException('Restrictions require a single complete governing source.');
            }
            $after['governing_delegation'] = $sources[0];
        } else {
            $key = $operation === 'delegation.create' ? 'delegations.issue' : 'delegations.govern';
            $grant = $this->evaluator->businessGrant($this->actor, $this->session, $this->secret, $key, $this->governor->id);
            if ($grant->source === 'delegated') {
                throw new InvalidArgumentException('Delegated authority cannot govern a Delegation.');
            }
        }
        $this->safeguards->verify($operation, $actor, $before, $after, $reason);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private function affectedTargets(array $snapshot): array
    {
        $anchor = $snapshot['anchor_id'] ?? null;
        if (($snapshot['record_family'] ?? null) !== null) {
            return is_string($anchor) ? [$anchor] : [];
        }
        $targets = $snapshot['targets'] ?? null;

        return is_string($targets) ? AuthorityEvidence::targets($targets) : [];
    }
}
