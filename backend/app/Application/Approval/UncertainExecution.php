<?php

declare(strict_types=1);

namespace App\Application\Approval;

use RuntimeException;

/** The domain adapter raises this only when the authoritative mutation outcome cannot be known. */
final class UncertainExecution extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Execution outcome requires reconciliation.');
    }
}
