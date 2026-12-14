<?php

declare(strict_types=1);

namespace App\Application\Authorization;

/** Revalidates that protected administrative recovery remains available after a governed change. */
interface AdministrativePathGuard
{
    public function assertPreserved(): void;
}
