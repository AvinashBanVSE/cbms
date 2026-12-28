<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportConversationOperations;
use App\Application\Support\SupportConversationLedger;
use App\Application\Support\SupportConversationProjection;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportConversationOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_conversation_append_uses_exact_support_binding(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['record_family'] ?? null) !== 'support'
                    || ($after['record_type'] ?? null) !== 'support_conversation_message'
                    || ($after['ticket_id'] ?? null) === null) {
                    throw new InvalidArgumentException('Support conversation binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportConversationOperations(new SupportConversationLedger(), $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $message = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $message, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000042', 'question', 'Authorized conversation ticket', 'Details.',
                'requester-42', 'account-42', 'organization-42', 'unit-42', 'provider-42', 'provider-42',
                'support-ticket-key-42', $actor, 'materialize authorized conversation ticket',
            );
            $operations->append(
                $message, $ticket, 1, 'MSG-000005', SupportConversationProjection::ProviderInternalNote,
                'provider-42', null, $actor, 'Authorized internal note.', 'support-message-key-44', $actor,
                'authorized internal note',
            );
        });

        self::assertSame(['support_conversation.append'], $guard->operations);
    }
}
