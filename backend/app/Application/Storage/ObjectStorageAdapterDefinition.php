<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** Immutable, non-secret registration for one provider-neutral adapter. */
final readonly class ObjectStorageAdapterDefinition
{
    /** @var non-empty-list<ObjectStorageCapability> */
    public array $capabilities;

    /**
     * @param  array<array-key,mixed>  $capabilities
     */
    public function __construct(
        public string $identity,
        public int $version,
        array $capabilities,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $identity) !== 1
            || $version < 1 || $capabilities === [] || ! array_is_list($capabilities)) {
            throw new InvalidArgumentException('Invalid object storage adapter definition.');
        }
        foreach ($capabilities as $capability) {
            if (! $capability instanceof ObjectStorageCapability) {
                throw new InvalidArgumentException('Invalid object storage adapter definition.');
            }
        }
        if (count(array_unique($capabilities, SORT_REGULAR)) !== count($capabilities)) {
            throw new InvalidArgumentException('Duplicate object storage adapter capability.');
        }

        /** @var non-empty-list<ObjectStorageCapability> $capabilities */
        $this->capabilities = $capabilities;
    }

    public function supports(ObjectStorageCapability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /** @return array{identity:string,version:int,capabilities:list<string>} */
    public function snapshot(): array
    {
        return [
            'identity' => $this->identity,
            'version' => $this->version,
            'capabilities' => array_map(static fn (ObjectStorageCapability $capability): string => $capability->value,
                $this->capabilities),
        ];
    }
}
