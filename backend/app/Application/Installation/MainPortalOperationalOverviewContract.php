<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** Protected read-only Main Portal overview contract; it grants no installation authority. */
interface MainPortalOperationalOverviewContract
{
    /** @return array{target: string, portal: string, owner: string, installation: string, generation: int, settings: list<array<string, mixed>>, operations: list<array<string, mixed>>} */
    public function read(CanonicalIdentifier $target): array;
}
