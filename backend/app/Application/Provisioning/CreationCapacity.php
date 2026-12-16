<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Execution\TrustedContext;
use App\Domain\BusinessIdentity\BusinessKind;
use InvalidArgumentException;

/** Pool identities supplied by the commercial owner, never by the creation request. */
final readonly class CreationCapacity
{
    public function __construct(
        public ?string $user,
        public ?string $providerCustomer,
        public ?string $businessUnit,
    ) {}

    /** @param  list<array<string,mixed>>  $reservations */
    public function assertReserved(TrustedContext $actor, CreationPlan $plan, array $reservations): void
    {
        $underProvider = $plan->kind === BusinessKind::Organization
            && ($actor->kind === 'provider' || $plan->selectedProvider !== null);
        if (($this->user !== null) !== ($plan->reuseAccount === null)
            || ($this->providerCustomer !== null) !== $underProvider
            || ($this->businessUnit !== null) !== $plan->kind->isUnit()) {
            throw new InvalidArgumentException('Creation capacity applicability mismatch.');
        }

        $entity = $this->businessUnit ?? $this->providerCustomer;
        $expected = [];
        if ($entity !== null) {
            $expected[$entity] = $plan->business->value;
        }
        if ($this->user !== null) {
            if ($this->user === $entity || $plan->accountBinding === null) {
                throw new InvalidArgumentException('Independent User capacity required.');
            }
            // The keyed account intent exists before the User ID is generated.
            $expected[$this->user] = $plan->accountBinding;
        }
        foreach ($reservations as $reservation) {
            $pool = $reservation['pool'] ?? null;
            if (! is_string($pool) || $pool === '' || ! isset($expected[$pool])
                || $expected[$pool] !== ($reservation['subject'] ?? null)) {
                throw new InvalidArgumentException('Unexpected creation reservation.');
            }
            unset($expected[$pool]);
        }
        if ($expected !== []) {
            throw new InvalidArgumentException('Required creation reservation missing.');
        }
    }
}
