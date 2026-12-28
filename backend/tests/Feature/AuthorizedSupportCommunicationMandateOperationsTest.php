<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportCommunicationMandateOperations;
use App\Application\Support\SupportCommunicationMandateLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportCommunicationMandateOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mandate_grant_and_use_require_central_authority(): void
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
                    || ($after['record_type'] ?? null) !== 'support_communication_mandate'
                    || ($after['sender_identity_reference'] ?? null) === null) {
                    throw new InvalidArgumentException('Support mandate binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportCommunicationMandateOperations(
            new SupportCommunicationMandateLedger(), $tickets, $guard,
        );
        $ticket = CanonicalIdentifier::generate();
        $mandate = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $mandate, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000081', 'complaint', 'Authorized mandate ticket', 'Details.',
                'requester-81', 'account-81', 'organization-81', 'unit-81', 'provider-81', 'provider-81',
                'support-ticket-key-81', $actor, 'materialize authorized mandate ticket',
            );
            $operations->grant(
                $mandate, $ticket, 'provider-81', 'context-81', 'complaint.response', 'service.communication',
                'reviewer-81', 'sender-identity-81', 'template-81', 'lawful-authority-81',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addMinutes(10),
                'support-mandate-key-81', $actor, 'grant authorized mandate',
            );
            $operations->assertUsable(
                $mandate, $ticket, 'provider-81', 'context-81', 'complaint.response',
                'service.communication', 'sender-identity-81', 'template-81', $actor,
                'revalidate authorized mandate',
            );
        });

        self::assertSame([
            'support_communication_mandates.grant', 'support_communication_mandates.use',
        ], $guard->operations);
    }
}
