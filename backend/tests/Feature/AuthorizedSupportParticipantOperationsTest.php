<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportParticipantOperations;
use App\Application\Support\SupportParticipantLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportParticipantOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_participant_grant_and_read_use_central_authority(): void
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
                    || ($after['record_type'] ?? null) !== 'support_ticket_participant'
                    || ($after['participant_reference'] ?? null) === null) {
                    throw new InvalidArgumentException('Support participant binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportParticipantOperations(new SupportParticipantLedger(), $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $participant, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000102', 'question', 'Authorized participant ticket', 'Details.',
                'requester-102', 'account-102', 'organization-102', 'unit-102', 'provider-102', 'provider-102',
                'support-ticket-key-102', $actor, 'materialize authorized participant ticket',
            );
            $operations->add(
                $participant, $ticket, 'participant-102', 'customer', 'account-102',
                'support.ticket', 'normal', 'support-participant-key-102', $actor, 'grant authorized participant',
            );
            $operations->assertCurrent(
                $participant, $ticket, 'participant-102', 'support.ticket', $actor, 'read authorized participant',
            );
        });

        self::assertSame(['support_participants.add', 'support_participants.read'], $guard->operations);
    }
}
