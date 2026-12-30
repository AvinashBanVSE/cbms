<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialReconciliationOutcome: string
{
    case Matched = 'matched';
    case Exception = 'exception';
    case Uncertain = 'uncertain';
}
