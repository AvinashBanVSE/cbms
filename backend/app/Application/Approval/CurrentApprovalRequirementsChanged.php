<?php

declare(strict_types=1);

namespace App\Application\Approval;

use RuntimeException;

/** Internal rollback signal; the durable invalidation is recorded after the execution envelope aborts. */
final class CurrentApprovalRequirementsChanged extends RuntimeException {}
