<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;

final readonly class TemplateSelection
{
    public function __construct(public CanonicalIdentifier $id, public int $version) {}
}
