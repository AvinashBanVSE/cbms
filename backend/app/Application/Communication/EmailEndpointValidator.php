<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Validates the canonical Email endpoint shape before it can enter a communication boundary. */
final class EmailEndpointValidator
{
    public static function accepts(mixed $email): bool
    {
        if (! is_string($email) || $email === '' || strlen($email) > 254 || $email !== trim($email)) {
            return false;
        }

        return preg_match('/\s/D', $email) !== 1
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
