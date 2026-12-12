<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Source-owned, ordered baseline revisions; never a runtime administrator setting. */
final class DevelopmentBaselineRevisions
{
    /**
     * @param  list<array{version: int, classification: string, provenance: string}>  $history
     * @return non-empty-list<array{version: int, classification: string, provenance: string}>
     */
    public static function validated(string $baseline, array $history, string $initialProvenance): array
    {
        if (! in_array($baseline, ['normal', 'sensitive'], true) || trim($initialProvenance) === '') {
            throw new InvalidArgumentException('Invalid development baseline.');
        }
        $revisions = $history === []
            ? [['version' => 1, 'classification' => $baseline, 'provenance' => $initialProvenance]]
            : $history;
        foreach ($revisions as $index => $revision) {
            if ($revision['version'] !== $index + 1
                || ! in_array($revision['classification'], ['normal', 'sensitive'], true)
                || trim($revision['provenance']) === '') {
                throw new InvalidArgumentException('Invalid development baseline revision history.');
            }
        }
        if ($revisions[count($revisions) - 1]['classification'] !== $baseline) {
            throw new InvalidArgumentException('Current baseline must match its latest development revision.');
        }

        return $revisions;
    }
}
