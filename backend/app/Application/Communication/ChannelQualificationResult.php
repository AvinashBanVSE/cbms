<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Actual result returned by a code-owned, provider-bound qualification probe. */
enum ChannelQualificationResult: string
{
    case Qualified = 'qualified';
    case NotQualified = 'not_qualified';
    case Indeterminate = 'indeterminate';
}
