<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use RuntimeException;

/** Stop the writer at its mandatory pre-write authority check, rolling back its savepoint. */
final class ProtectionPreview extends RuntimeException implements DataProtectionChangeAuthority
{
    public function __construct(public readonly ?DataProtectionChange $change = null)
    {
        parent::__construct('Preview only.');
    }

    public function authorize(DataProtectionChange $change): never
    {
        throw new self($change);
    }
}
