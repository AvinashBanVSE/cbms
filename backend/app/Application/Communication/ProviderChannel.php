<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Provider-backed channel identities; In-app has a separate internal persistence contract. */
enum ProviderChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
    case MobilePush = 'mobile_push';
    case DesktopPush = 'desktop_push';
}
