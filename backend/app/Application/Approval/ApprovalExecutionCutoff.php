<?php

declare(strict_types=1);

namespace App\Application\Approval;

use RuntimeException;

/** Internal control flow: rollback execution before expiry is committed separately. */
final class ApprovalExecutionCutoff extends RuntimeException
{
}
