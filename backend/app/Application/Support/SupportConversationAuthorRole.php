<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Reply author classes derived from the persisted support participant role. */
enum SupportConversationAuthorRole: string
{
    case Customer = 'customer';
    case DeskAgent = 'provider_agent';

    public static function fromParticipantRole(string $role): self
    {
        return self::tryFrom($role)
            ?? throw new InvalidArgumentException('Support reply author role is unavailable.');
    }

    public function notificationEvent(): string
    {
        return $this === self::Customer
            ? 'support.ticket.customer_reply'
            : 'support.ticket.agent_reply';
    }
}
