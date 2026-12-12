<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

/** Current central management authority plus domain ceiling and independent execution safeguards. */
interface DataProtectionChangeAuthority
{
    public function authorize(DataProtectionChange $change): void;
}
