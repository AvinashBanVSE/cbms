<?php

declare(strict_types=1);

namespace App\Domain\AccountIdentity;

enum AssociationAction: string
{
    case Establish = 'establish';
    case Suspend = 'suspend';
    case Activate = 'activate';
    case Revoke = 'revoke';
}
