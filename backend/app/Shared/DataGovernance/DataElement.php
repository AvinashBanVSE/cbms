<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Stable semantic identity and development-controlled minimum for one classified element. */
final readonly class DataElement
{
    public string $identity;

    /** @param list<string> $clearanceOperations */
    public function __construct(
        public string $resource,
        public string $field,
        public string $baseline,
        public bool $nonDisclosable = false,
        ?string $identity = null,
        public bool $customerCustomizable = false,
        public array $clearanceOperations = [],
    ) {
        $this->identity = $identity ?? $resource.'.'.$field;
        if (preg_match('/^[a-z][a-z0-9_.]*$/D', $resource) !== 1
            || preg_match('/^[a-z][a-z0-9_.]*$/D', $field) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]*$/D', $this->identity) !== 1
            || ! in_array($baseline, ['normal', 'sensitive'], true)
            || ($nonDisclosable && $baseline !== 'sensitive')
            || ($customerCustomizable && $baseline !== 'normal')) {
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
