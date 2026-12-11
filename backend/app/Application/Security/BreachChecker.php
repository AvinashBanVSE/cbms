<?php

declare(strict_types=1);

namespace App\Application\Security;

use SensitiveParameter;

interface BreachChecker
{
    /** Unknown/unavailable must throw, never return false. */
    public function isBreached(#[SensitiveParameter] string $password): bool;
}
