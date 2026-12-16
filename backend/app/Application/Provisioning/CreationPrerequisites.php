<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;

/** Owning packages must implement actual current authority, commercial and role records before serving. */
interface CreationPrerequisites
{
    public function assertCurrentCreator(TrustedContext $actor, CreationPlan $plan): void;

    /**
     * Select the actual Subscription and reserve exact applicable pools before account writing.
     * A unit has no separate Subscription. A null result cannot authorize profiled creation.
     */
    public function assertCommercialBeforeAccount(CreationPlan $plan, CanonicalIdentifier $business, string $attempt): ?CreationCapacity;

    /** Actual entity-owned Role, assignment, scope/grants and allocation; never infer them from designation or Ownership. */
    public function assertCompleteAuthorityAndCapacity(CreationPlan $plan, CanonicalIdentifier $business, CanonicalIdentifier $account, string $attempt): void;
}
