<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportCommunicationMandateLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportCommunicationMandateLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mandate_replay_and_use_require_exact_context_and_validity(): void
    {
        $tickets = new SupportTicketLedger();
        $mandates = new SupportCommunicationMandateLedger();
        $ticket = CanonicalIdentifier::generate();
        $mandate = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $mandates, $ticket, $mandate, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000080', 'complaint', 'Mandate ticket', 'Details.',
                'requester-80', 'account-80', 'organization-80', 'unit-80', 'provider-80', 'provider-80',
                'support-ticket-key-80', $actor, 'materialize mandate ticket',
            );
            $from = CarbonImmutable::now()->subMinute();
            $until = CarbonImmutable::now()->addMinutes(10);
            $arguments = [
                $mandate, $ticket, 'provider-80', 'context-80', 'complaint.response', 'service.communication',
                'reviewer-80', 'sender-identity-80', 'template-80', 'lawful-authority-80', $from, $until,
                'support-mandate-key-80', $actor, 'grant bounded complaint communication',
            ];
            $mandates->grant(...$arguments);
            $mandates->grant(...$arguments);
            $usable = $mandates->assertUsable(
                $mandate, $ticket, 'provider-80', 'context-80', 'complaint.response',
                'service.communication', 'sender-identity-80', 'template-80',
            );
            self::assertSame('lawful-authority-80', $usable['authorization_reference']);
            $mandates->revoke($mandate, 1, $actor, 'revoke complaint mandate');
            $this->expectException(InvalidArgumentException::class);
            $mandates->assertUsable(
                $mandate, $ticket, 'provider-80', 'context-80', 'complaint.response',
                'service.communication', 'sender-identity-80', 'template-80',
            );
        });
    }
}
