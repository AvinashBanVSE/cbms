<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedInternalAssistanceOperations;
use App\Application\Support\InternalAssistanceRequestLedger;
use App\Application\Support\InternalAssistanceRequestState;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedInternalAssistanceOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_authorized_iar_operations_preserve_source_ticket_binding(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['record_family'] ?? null) !== 'support') {
                    throw new InvalidArgumentException('Support record family unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $requestOperations = new AuthorizedInternalAssistanceOperations(new InternalAssistanceRequestLedger(), $guard);
        $ticket = CanonicalIdentifier::generate();
        $request = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $requestOperations, $ticket, $request, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000009', 'incident', 'Incident', 'Details.',
                'requester-9', 'account-9', 'organization-9', 'unit-9', 'provider-9', 'provider-9',
                'support-ticket-key-9', $actor, 'materialize IAR source',
            );
            $requestOperations->create(
                $request, 'IAR-000003', $ticket, 'provider-desk-9', 'main-portal-desk',
                'continuity.review', 'iar-key-3', $actor, 'authorized IAR create',
            );
            $requestOperations->transition(
                $request, 1, InternalAssistanceRequestState::Accepted, $actor, 'authorized IAR accept',
            );
        });

        self::assertSame(['support_iar.create', 'support_iar.transition'], $guard->operations);
    }

    public function test_iar_guard_rejection_prevents_creation(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                throw new InvalidArgumentException('IAR authority unavailable.');
            }
        };
        $operations = new AuthorizedInternalAssistanceOperations(new InternalAssistanceRequestLedger(), $guard);
        $ticket = CanonicalIdentifier::generate();
        $request = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($operations, $ticket, $request, $actor): void {
            $operations->create(
                $request, 'IAR-000004', $ticket, 'provider-desk-10', 'main-portal-desk',
                'security.review', 'iar-key-4', $actor, 'rejected IAR create',
            );
        });
    }
}
