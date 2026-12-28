<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** Stable logical-data identity shared by authorized storage placements. */
final readonly class ObjectStorageLogicalReference
{
    private function __construct(
        public string $scope,
        public string $stableId,
    ) {}

    public static function fromReference(ObjectStorageReference $reference): self
    {
        return new self($reference->scope, $reference->stableId);
    }

    public static function fromStrings(string $scope, string $stableId): self
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,99}$/D', $scope) !== 1
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $stableId) !== 1) {
            throw new InvalidArgumentException('Object storage logical reference unavailable.');
        }

        return new self($scope, $stableId);
    }

    public function key(): string
    {
        return $this->scope.':'.$this->stableId;
    }
}
