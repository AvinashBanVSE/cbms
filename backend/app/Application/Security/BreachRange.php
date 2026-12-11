<?php

declare(strict_types=1);

namespace App\Application\Security;

use RuntimeException;

/** Strict reader for HIBP suffix ranges and authenticated local range artifacts. */
final class BreachRange
{
    public static function contains(string $body, string $suffix): bool
    {
        $seen = [];
        $found = false;
        foreach (preg_split('/\r?\n/', rtrim($body, "\r\n")) ?: [] as $line) {
            if ($line === '' && $body === '') {
                continue;
            }
            if (! preg_match('/\A([A-F0-9]{35}):([0-9]+)\z/D', $line, $parts) || isset($seen[$parts[1]])) {
                throw new RuntimeException('Invalid breach range.');
            }
            $seen[$parts[1]] = true;
            if (hash_equals($suffix, $parts[1]) && trim($parts[2], '0') !== '') {
                $found = true;
            }
        }

        return $found;
    }
}
