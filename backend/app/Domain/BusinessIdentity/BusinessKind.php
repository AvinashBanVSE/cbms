<?php

declare(strict_types=1);

namespace App\Domain\BusinessIdentity;

enum BusinessKind: string
{
    case Provider = 'provider';
    case Organization = 'organization';
    case Distributor = 'distributor';
    case Shop = 'shop';

    public function isUnit(): bool
    {
        return $this === self::Distributor || $this === self::Shop;
    }
}
