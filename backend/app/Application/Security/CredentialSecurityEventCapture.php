<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;

/** Captures committed credential and authenticator changes without dispatch authority. */
final readonly class CredentialSecurityEventCapture
{
    private ExecutionTransaction $execution;

    public function __construct(EventRegistry $events)
    {
        SecurityEventContracts::register($events);
        $this->execution = new ExecutionTransaction($events);
    }

    public function passwordChanged(CanonicalIdentifier $account, CanonicalIdentifier $flow, int $generation, string $operation): void
    {
        if ($generation < 1) {
            throw new \InvalidArgumentException('Credential event generation unavailable.');
        }
        $facts = ['account' => $account->value, 'flow' => $flow->value, 'operation' => $operation];
        $fingerprint = hash('sha256', json_encode([...$facts, 'generation' => $generation], JSON_THROW_ON_ERROR));
        $key = $flow->value;
        $event = SecurityEventContracts::PASSWORD_CHANGED;

        $this->execution->execute('security', $event, $account->value, $key, $fingerprint,
            'system:credential-lifecycle', function (string $attempt) use ($event, $facts, $flow): string {
                $this->execution->recordEvent($attempt, $event, 'security', $facts);

                return $flow->value;
            });
    }

    public function authenticatorChanged(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        string $operation,
    ): void {
        $facts = ['account' => $account->value, 'flow' => $flow->value, 'operation' => $operation];
        $fingerprint = hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR));
        $event = SecurityEventContracts::AUTHENTICATOR_CHANGED;

        $this->execution->execute('security', $event, $account->value, $flow->value, $fingerprint,
            'system:credential-lifecycle', function (string $attempt) use ($event, $facts, $flow): string {
                $this->execution->recordEvent($attempt, $event, 'security', $facts);

                return $flow->value;
            });
    }
}
