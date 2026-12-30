<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;

final readonly class CommercialPurchasedAddonRenewalDefinition
{
    public function __construct(
        public CanonicalIdentifier $currentAddon,
        public CommercialPurchasedAddonDefinition $replacement,
    ) {}
}
