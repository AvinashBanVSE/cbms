<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Final boundary for current central authority, disclosure, basis, consent and purpose checks. */
interface RecoveryNoticeDispatchAdmission
{
    public function assertCurrent(RecoveryNoticeIntent $intent, ProviderRouteSelectionCandidate $route): void;
}
