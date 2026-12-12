<?php

declare(strict_types=1);

namespace App\Application\Approval;

/** GF-04D supplies current data-protection and reviewer authority; booleans are not accepted here. */
interface ApprovalProjectionAccess
{
    /** @param array<string,mixed> $request */
    public function mayViewSummary(array $request): bool;

    /** @param array<string,mixed> $event */
    public function mayViewHistory(array $event): bool;
}
