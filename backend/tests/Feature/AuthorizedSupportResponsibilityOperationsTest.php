<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportResponsibilityOperations;
use App\Application\Support\SupportResponsibilityLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportResponsibilityOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_responsibility_assignment_uses_central_exact_binding(): void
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
                    || ($after['record_type'] ?? null) !== 'support_ticket_responsibility'
                    || ($after['ticket_id'] ?? null) === null) {
                    throw new InvalidArgumentException('Support responsibility binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportResponsibilityOperations(new SupportResponsibilityLedger(), $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $responsibility = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $responsibility, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000052', 'question', 'Authorized assignment ticket', 'Details.',
                'requester-52', 'account-52', 'organization-52', 'unit-52', 'provider-52', 'provider-52',
                'support-ticket-key-52', $actor, 'materialize authorized responsibility ticket',
            );
            $operations->assign(
                $responsibility, $ticket, 1, 'ASN-000004', 'desk-52', 'queue-52', 'agent-52',
                'support-assignment-key-53', $actor, 'authorized responsibility assignment',
            );
        });

        self::assertSame(['support_responsibility.assign'], $guard->operations);
    }
}
