<?php

declare(strict_types=1);

namespace App\Application\Security;

enum RecoveryChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
}
