<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Deterministic priority selection over already eligible exact-context routes; it never dispatches. */
final class ProviderRouteSelector
{
    /**
     * @param  list<mixed>  $eligible
     */
    public function select(
        array $eligible,
        ProviderChannel $channel,
        string $purpose,
        string $contextKind,
        CanonicalIdentifier $contextId,
    ): ProviderRouteSelectionCandidate {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1
            || ! in_array($contextKind, ['main', 'provider', 'customer'], true)) {
            throw new InvalidArgumentException('Eligible provider route is unavailable.');
        }

        /** @var list<ProviderRouteSelectionCandidate> $matches */
        $matches = [];
        foreach ($eligible as $candidate) {
            if (! $candidate instanceof ProviderRouteSelectionCandidate
                || ! self::hasCompleteDispatchBinding($candidate)) {
                throw new InvalidArgumentException('Eligible provider route is unavailable.');
            }
            if ($candidate->channel === $channel && $candidate->purpose === $purpose
                && $candidate->contextKind === $contextKind && $candidate->contextId->value === $contextId->value) {
                $matches[] = $candidate;
            }
        }
        if ($matches === []) {
            throw new InvalidArgumentException('Eligible provider route is unavailable.');
        }

        usort($matches, static fn (ProviderRouteSelectionCandidate $left, ProviderRouteSelectionCandidate $right): int => $left->priority <=> $right->priority);
        if (isset($matches[1]) && $matches[0]->priority === $matches[1]->priority) {
            throw new InvalidArgumentException('Eligible provider route priority is ambiguous.');
        }

        return $matches[0];
    }

    private static function hasCompleteDispatchBinding(ProviderRouteSelectionCandidate $candidate): bool
    {
        return $candidate->routeVersion !== null
            && $candidate->connectionId !== null
            && $candidate->connectionVersion !== null
            && $candidate->credentialReference !== null
            && $candidate->credentialGeneration !== null
            && $candidate->senderIdentityReference !== null;
    }
}
