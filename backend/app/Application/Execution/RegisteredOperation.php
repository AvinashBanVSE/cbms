<?php

declare(strict_types=1);

namespace App\Application\Execution;

use InvalidArgumentException;

/** Metadata only; registration never grants authority or makes an operation executable. */
final readonly class RegisteredOperation
{
    /**
     * @param  list<string>  $contexts
     * @param  list<string>  $requiredSettings
     */
    public function __construct(
        public string $key,
        public string $owner,
        public string $source,
        public array $contexts,
        public array $requiredSettings = [],
        public string $authoritySource = 'central-evaluator',
        public ?string $recordFamily = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $key) !== 1
            || $owner === '' || $source === '' || $contexts === []
            || array_diff($contexts, ['main', 'provider', 'organization', 'unit']) !== []
            || count($contexts) !== count(array_unique($contexts))
            || count($requiredSettings) !== count(array_unique($requiredSettings))
            || ! in_array($recordFamily, [null, 'mapping', 'support', 'session'], true)
            || ! in_array($authoritySource, ['central-evaluator', 'protected-installation', 'own-account-security', 'restricted-session', 'session-internal', 'protected-owner-console'], true)) {
            throw new InvalidArgumentException('Invalid operation registration.');
        }
    }
}
