<?php

declare(strict_types=1);

namespace App\Application\Approval;

enum ApprovalConditionType: string
{
    case STRING = 'string';
    case INTEGER = 'integer';
    case BOOLEAN = 'boolean';
    case UUID = 'uuid';
    case DATE = 'date';
    case ENUM = 'enum';
}
