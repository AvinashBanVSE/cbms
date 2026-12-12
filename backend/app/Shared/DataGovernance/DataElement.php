<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Stable semantic identity and development-controlled minimum for one classified element. */
final readonly class DataElement
{
    public string $identity;

    /** @var non-empty-list<array{version: int, classification: string, provenance: string}> */
    public array $baselineHistory;

    /**
     * @param  list<string>  $clearanceOperations
     * @param  list<array{version: int, classification: string, provenance: string}>  $baselineHistory
     */
    public function __construct(
        public string $resource,
        public string $field,
        public string $baseline,
        public bool $nonDisclosable = false,
        ?string $identity = null,
        public bool $customerCustomizable = false,
        public array $clearanceOperations = [],
        array $baselineHistory = [],
        public string $source = 'development-registration',
        public string $use = 'classified Resource field',
    ) {
        $this->identity = $identity ?? $resource.'.'.$field;
        if (preg_match('/^[a-z][a-z0-9_.]*$/D', $resource) !== 1
            || preg_match('/^[a-z][a-z0-9_.]*$/D', $field) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]*$/D', $this->identity) !== 1
            || ! in_array($baseline, ['normal', 'sensitive'], true)
            || ($nonDisclosable && $baseline !== 'sensitive')
            || ($customerCustomizable && $baseline !== 'normal')
            || trim($source) === '' || trim($use) === '') {
            throw new InvalidArgumentException('Invalid data element definition.');
        }
        $this->baselineHistory = DevelopmentBaselineRevisions::validated($baseline, $baselineHistory, $source);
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
