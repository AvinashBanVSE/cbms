<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Shared\Identity\CanonicalIdentifier;

/** Domain-owned authoritative evidence for an uncertain direct execution attempt. */
interface DirectExecutionOutcome
{
    /** @param array<string,mixed> $payload */
    public function directOutcome(ApprovalResolutionContext $context, array $payload, CanonicalIdentifier $attempt): ExecutionEvidence;
}
