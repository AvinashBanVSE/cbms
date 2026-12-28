<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;
use SensitiveParameter;

/** No credential can be established until a trusted breach source is configured. */
final class FailClosedBreachChecker implements BreachChecker
{
    public function isBreached(#[SensitiveParameter] string $password): bool
    {
        throw new InvalidArgumentException('Credential breach validation unavailable.');
    }
}
