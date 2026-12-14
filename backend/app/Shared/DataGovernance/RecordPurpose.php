<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** One development-registered record purpose; policy values remain with their owning domain. */
final readonly class RecordPurpose
{
    /**
     * @param  list<string>  $contexts
     * @param  list<string>  $dependencies
     * @param  list<string>  $tables  Physical tables containing this record type
     */
    public function __construct(
        public string $code,
        public int $category,
        public string $owner,
        public string $source,
        public string $purpose,
        public string $classification,
        public bool $nonDisclosable,
        public array $contexts,
        public string $anchor,
        public ?string $policyCode = null,
        public bool $archiveEligible = false,
        public bool $restoreEligible = false,
        public bool $disposalEligible = false,
        public string $storage = '',
        public string $access = '',
        public array $dependencies = [],
        public string $acceptance = '',
        public array $tables = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $code) !== 1
            || $category < 1 || $category > 20 || $owner === '' || $source === '' || $purpose === ''
            || in_array($classification, ['normal', 'sensitive'], true) === false
            || ($nonDisclosable && $classification !== 'sensitive') || $contexts === []
            || count($contexts) !== count(array_unique($contexts))
            || array_diff($contexts, ['main', 'provider', 'organization', 'unit']) !== []
            || in_array($anchor, ['created', 'completed', 'effective_end', 'business_lifetime'], true) === false
            || $policyCode === '' || count($dependencies) !== count(array_unique($dependencies))
            || count($tables) !== count(array_unique($tables))
            || array_filter($tables, static fn (string $table): bool => preg_match('/^[a-z][a-z0-9_]*$/D', $table) !== 1) !== []) {
            throw new InvalidArgumentException('Invalid record purpose.');
        }
    }
}
