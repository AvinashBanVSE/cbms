<?php

declare(strict_types=1);

namespace App\Application\Approval;

use RuntimeException;

/** One indistinguishable error for inaccessible requests, reviewers, policies and protected evidence. */
final class ApprovalSecureError extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The approval operation is unavailable.');
    }
}
