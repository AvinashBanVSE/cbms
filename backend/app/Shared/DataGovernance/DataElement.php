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
     * @param list<string> $clearanceOperations
     * @param list<array{version: int, classification: string, provenance: string}> $baselineHistory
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
        $history = $baselineHistory === []
            ? [['version' => 1, 'classification' => $baseline, 'provenance' => 'development:initial-registration']]
            : $baselineHistory;
        if (! array_is_list($history)) {
            throw new InvalidArgumentException('Invalid development baseline revision history.');
        }
        foreach ($history as $index => $revision) {
            if (($revision['version'] ?? null) !== $index + 1
                || ! in_array($revision['classification'] ?? null, ['normal', 'sensitive'], true)
                || ! is_string($revision['provenance'] ?? null)
                || trim($revision['provenance']) === '') {
                throw new InvalidArgumentException('Invalid development baseline revision history.');
            }
        }
        if ($history[count($history) - 1]['classification'] !== $baseline) {
            throw new InvalidArgumentException('Current baseline must match its latest development revision.');
        }
        $this->baselineHistory = $history;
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
