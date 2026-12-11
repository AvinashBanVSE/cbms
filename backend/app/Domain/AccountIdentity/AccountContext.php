<?php

declare(strict_types=1);

namespace App\Domain\AccountIdentity;

enum AccountContext: string
{
    case Main = 'main';
    case Provider = 'provider';
    case Customer = 'customer';
}
