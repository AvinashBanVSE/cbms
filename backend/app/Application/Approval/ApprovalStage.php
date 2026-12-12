<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** One frozen quorum requirement. Candidate identities are resolved separately by the reviewer binding. */
final readonly class ApprovalStage
{
    /** @param list<array{kind:string,reference:string}> $reviewerSelectors */
    public function __construct(
        public string $key,
        public int $ordinal,
        public int $requiredCount,
        public array $reviewerSelectors,
        public string $mode = 'count',
    ) {
        if ($key === '' || $ordinal < 0 || $requiredCount < 1
            || ! in_array($mode, ['single', 'multiple', 'parallel', 'sequential', 'one_of_two', 'all_eligible', 'count'], true)) {
            throw new InvalidArgumentException('Invalid approval stage.');
        }
        $seen = [];
        foreach ($reviewerSelectors as $selector) {
            if (! isset($selector['kind'], $selector['reference']) || ! in_array($selector['kind'], ['user', 'role'], true) || $selector['reference'] === '') {
                throw new InvalidArgumentException('Invalid reviewer selector.');
            }
            $identity = $selector['kind'].':'.$selector['reference'];
            if (isset($seen[$identity])) {
                throw new InvalidArgumentException('Duplicate reviewer selector.');
            }
            $seen[$identity] = true;
        }
    }
}
