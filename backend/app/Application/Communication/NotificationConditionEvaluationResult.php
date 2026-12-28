<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum NotificationConditionEvaluationResult: string
{
    case Matched = 'matched';
    case NotMatched = 'not_matched';
    case Indeterminate = 'indeterminate';
}
