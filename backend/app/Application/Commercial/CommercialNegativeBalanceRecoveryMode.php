<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialNegativeBalanceRecoveryMode: string
{
    case CarryForward = 'carry_forward';
    case Receivable = 'receivable';
    case Repayment = 'repayment';
    case WriteOff = 'write_off';
}
