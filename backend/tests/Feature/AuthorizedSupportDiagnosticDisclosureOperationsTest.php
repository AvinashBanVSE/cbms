<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportDiagnosticDisclosureOperations;
use App\Application\Support\SupportDiagnosticDisclosureLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportDiagnosticDisclosureOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_diagnostic_grant_and_revalidation_use_central_authority(): void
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
                    || ($after['record_type'] ?? null) !== 'support_diagnostic_disclosure'
                    || ($after['projection_reference'] ?? null) === null) {
                    throw new InvalidArgumentException('Support diagnostic binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportDiagnosticDisclosureOperations(
            new SupportDiagnosticDisclosureLedger(), $tickets, $guard,
        );
        $ticket = CanonicalIdentifier::generate();
        $disclosure = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $disclosure, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000072', 'question', 'Authorized diagnostic ticket', 'Details.',
                'requester-72', 'account-72', 'organization-72', 'unit-72', 'provider-72', 'provider-72',
                'support-ticket-key-72', $actor, 'materialize authorized diagnostic ticket',
            );
            $operations->grant(
                $disclosure, $ticket, 'requester-72', 'recipient-72', 'service.diagnostic',
                'allowlisted.redacted_snapshot', 'projection-72', 'authority-72', 'approval-72',
                CarbonImmutable::now()->addMinutes(10), 'support-diagnostic-key-72', $actor,
                'grant authorized diagnostic projection',
            );
            $operations->assertUsable(
                $disclosure, $ticket, 'recipient-72', 'service.diagnostic', 'projection-72',
                $actor, 'revalidate diagnostic projection',
            );
        });

        self::assertSame([
            'support_diagnostic_disclosures.grant', 'support_diagnostic_disclosures.read',
        ], $guard->operations);
    }
}
