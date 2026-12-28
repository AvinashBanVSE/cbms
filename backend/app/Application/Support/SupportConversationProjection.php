<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportConversationProjection: string
{
    case CustomerReply = 'customer_reply';
    case ProviderInternalNote = 'provider_internal_note';
    case MainPortalInternalNote = 'main_portal_internal_note';
    case EscalationMessage = 'escalation_message';
    case SystemEvent = 'system_event';
}
