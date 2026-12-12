<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves the governed validity of one restricted initial-setup session. */
interface SetupSessionValidityResolver
{
    public function minutes(CanonicalIdentifier $scope): int;

    public function temporaryPasswordMinutes(CanonicalIdentifier $scope): int;

    /** @return array{sessionMinutes:int, temporaryPasswordMinutes:int, provenance:array<string, mixed>} */
    public function policy(CanonicalIdentifier $scope): array;
}
