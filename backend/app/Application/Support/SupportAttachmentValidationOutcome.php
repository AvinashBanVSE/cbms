<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportAttachmentValidationOutcome: string
{
    case Clear = 'clear';
    case Malicious = 'malicious';
    case Unavailable = 'unavailable';
}
