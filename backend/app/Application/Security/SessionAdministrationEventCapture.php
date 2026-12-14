<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;

/** Captures committed administrative session-revocation intent; delivery remains separately owned. */
final readonly class SessionAdministrationEventCapture
{
    public const EVENT = 'security.session_revoked';

    public function __construct(private ExecutionTransaction $execution, EventRegistry $events)
    {
        $events->register(self::EVENT, 'security');
    }

    /** @param list<array{session: string, outcome: string, expected_generation: int, actual_generation: int}> $outcomes */
    public function record(CanonicalIdentifier $attempt, CanonicalIdentifier $account,
        SessionAdministrationOperation $operation, array $outcomes): void
    {
        foreach ($outcomes as $outcome) {
            if ($outcome['outcome'] !== 'revoked') {
                continue;
            }
            $this->execution->recordEvent($attempt->value, self::EVENT, 'security', [
                'account' => $account->value,
                'session' => $outcome['session'],
                'operation' => $operation->value,
            ]);
        }
    }
}
