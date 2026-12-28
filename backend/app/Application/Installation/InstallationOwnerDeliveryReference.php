<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;

/** Stable, non-secret idempotency reference for one protected owner delivery. */
final readonly class InstallationOwnerDeliveryReference
{
    private function __construct(public string $value) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Protected owner delivery reference unavailable.');
        }

        return new self($value);
    }
}
