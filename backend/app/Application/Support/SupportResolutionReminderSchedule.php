<?php

declare(strict_types=1);

namespace App\Application\Support;

use Carbon\CarbonImmutable;

/** Encodes the approved Support resolution reminder offsets without dispatching or closing tickets. */
final readonly class SupportResolutionReminderSchedule
{
    /** @return list<array{day:int,due_at:CarbonImmutable}> */
    public function reminders(CarbonImmutable $resolvedAt): array
    {
        $resolvedAt = $resolvedAt->utc();

        return array_map(
            static fn (int $day): array => ['day' => $day, 'due_at' => $resolvedAt->addDays($day)],
            [3, 6],
        );
    }

    public function automaticClosureAt(CarbonImmutable $resolvedAt): CarbonImmutable
    {
        return $resolvedAt->utc()->addDays(7);
    }
}
