<?php

declare(strict_types=1);

namespace App\Application\Security;

interface BreachChecker
{
    /** Unknown/unavailable must throw, never return false. */
    public function isBreached(string $password): bool;
}
