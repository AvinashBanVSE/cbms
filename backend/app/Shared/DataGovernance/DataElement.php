<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Stable semantic identity and development-controlled minimum for one classified element. */
final readonly class DataElement
{
    public function __construct(
        public string $resource,
        public string $field,
        public string $baseline,
        public bool $nonDisclosable = false,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.]*$/D', $resource) !== 1
            || preg_match('/^[a-z][a-z0-9_.]*$/D', $field) !== 1
            || ! in_array($baseline, ['normal', 'sensitive'], true)
            || ($nonDisclosable && $baseline !== 'sensitive')) {
            throw new InvalidArgumentException('Invalid data element definition.');
        }
    }

    /** @param list<string> $applicableBoundaries */
    public function effective(array $applicableBoundaries = []): string
    {
        foreach ($applicableBoundaries as $boundary) {
            if (! in_array($boundary, ['normal', 'sensitive'], true)) {
                throw new InvalidArgumentException('Invalid classification boundary.');
            }
        }

        return $this->baseline === 'sensitive' || in_array('sensitive', $applicableBoundaries, true)
            ? 'sensitive' : 'normal';
    }
}
