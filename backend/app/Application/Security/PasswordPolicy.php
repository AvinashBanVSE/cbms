<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;
use SensitiveParameter;

final readonly class PasswordPolicy
{
    public function __construct(
        public int $minimum = 8,
        public int $maximum = 128,
        public int $history = 5,
        public bool $uppercase = false,
        public bool $lowercase = false,
        public bool $number = false,
        public bool $special = false,
        public bool $protectedOwner = false,
    ) {
        if ($minimum < ($protectedOwner ? 15 : 8) || $maximum < max($minimum, 64) ||
            $history < 5 || $history > 10) {
            throw new InvalidArgumentException('Invalid effective password policy.');
        }
    }

    public function validate(#[SensitiveParameter] string $password): void
    {
        if (strlen($password) < $this->minimum || strlen($password) > $this->maximum ||
            preg_match('/\A[!-~]+\z/D', $password) !== 1 ||
            ($this->uppercase && preg_match('/[A-Z]/', $password) !== 1) ||
            ($this->lowercase && preg_match('/[a-z]/', $password) !== 1) ||
            ($this->number && preg_match('/[0-9]/', $password) !== 1) ||
            ($this->special && preg_match('/[^A-Za-z0-9]/', $password) !== 1)) {
            throw new InvalidArgumentException('Password does not meet effective policy.');
        }
    }
}
