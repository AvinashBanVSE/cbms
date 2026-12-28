<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportDiagnosticDisclosureLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportDiagnosticDisclosureLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_diagnostic_disclosure_is_idempotent_and_expires_or_revokes(): void
    {
        $tickets = new SupportTicketLedger();
        $disclosures = new SupportDiagnosticDisclosureLedger();
        $ticket = CanonicalIdentifier::generate();
        $disclosure = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $disclosures, $ticket, $disclosure, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000070', 'question', 'Diagnostic ticket', 'Details.',
                'requester-70', 'account-70', 'organization-70', 'unit-70', 'provider-70', 'provider-70',
                'support-ticket-key-70', $actor, 'materialize diagnostic ticket',
            );
            $expires = CarbonImmutable::now()->addMinutes(10);
            $arguments = [
                $disclosure, $ticket, 'requester-70', 'recipient-70', 'security.diagnostic',
                'allowlisted.redacted_snapshot', 'projection-70', 'authority-70', 'approval-70', $expires,
                'support-diagnostic-key-70', $actor, 'grant bounded diagnostic projection',
            ];
            $disclosures->grant(...$arguments);
            $disclosures->grant(...$arguments);
            $usable = $disclosures->assertUsable(
                $disclosure, $ticket, 'recipient-70', 'security.diagnostic', 'projection-70',
            );
            self::assertSame('allowlisted.redacted_snapshot', $usable['field_scope']);
            $disclosures->revoke($disclosure, 1, $actor, 'revoke diagnostic projection');
            $this->expectException(InvalidArgumentException::class);
            $disclosures->assertUsable($disclosure, $ticket, 'recipient-70', 'security.diagnostic', 'projection-70');
        });
    }

    public function test_diagnostic_disclosure_rejects_expired_grant(): void
    {
        $tickets = new SupportTicketLedger();
        $disclosures = new SupportDiagnosticDisclosureLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $disclosures, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000071', 'question', 'Expired diagnostic ticket', 'Details.',
                'requester-71', 'account-71', 'organization-71', 'unit-71', 'provider-71', 'provider-71',
                'support-ticket-key-71', $actor, 'materialize expired diagnostic ticket',
            );
            $disclosures->grant(
                CanonicalIdentifier::generate(), $ticket, 'requester-71', 'recipient-71', 'service.diagnostic',
                'allowlisted.redacted_snapshot', 'projection-71', 'authority-71', 'approval-71',
                CarbonImmutable::now()->subMinute(), 'support-diagnostic-key-71', $actor, 'reject expired grant',
            );
        });
    }
}
