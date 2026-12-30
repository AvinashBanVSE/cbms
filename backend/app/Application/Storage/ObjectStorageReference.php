<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** A scoped stable reference; it deliberately contains no provider locator or URL. */
final readonly class ObjectStorageReference
{
    private function __construct(
        public string $scope,
        public string $stableId,
    ) {}

    public static function fromStrings(string $scope, string $stableId): self
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,99}$/D', $scope) !== 1
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $stableId) !== 1) {
            throw new InvalidArgumentException('Object storage reference unavailable.');
        }

        return new self($scope, $stableId);
    }

    public static function fromKey(string $key): self
    {
        $separator = strpos($key, ':');
        if ($separator === false) {
            throw new InvalidArgumentException('Object storage reference unavailable.');
        }

        return self::fromStrings(substr($key, 0, $separator), substr($key, $separator + 1));
    }

    public function key(): string
    {
        return $this->scope.':'.$this->stableId;
    }
}
