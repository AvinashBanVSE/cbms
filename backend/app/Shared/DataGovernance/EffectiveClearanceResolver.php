<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use DateTimeImmutable;

/** Central pure resolver. Each grant is matched whole; dimensions are never joined across grants. */
final class EffectiveClearanceResolver
{
    /** @param list<SensitiveClearanceGrant> $grants @param list<string> $currentRoles */
    public function resolve(
        ClearanceContext $context,
        DateTimeImmutable $at,
        string $user,
        array $currentRoles,
        array $grants,
    ): EffectiveClearance {
        if (! $context->eligible) {
            return new EffectiveClearance(false, false);
        }

        $matching = [];
        foreach ($grants as $grant) {
            if ($grant->matches($context, $at, $user, $currentRoles)) {
                $matching[] = $grant->id;
            }
        }

        return new EffectiveClearance(true, $matching !== [], $matching);
    }
}
