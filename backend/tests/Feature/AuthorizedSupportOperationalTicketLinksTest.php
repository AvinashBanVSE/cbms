<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportOperationalTicketLinks;
use App\Application\Support\MajorIncidentLedger;
use App\Application\Support\SupportOperationalTicketLinkLedger;
use App\Application\Support\SupportProblemLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportOperationalTicketLinksTest extends TestCase
{
    use DatabaseTransactions;

    public function test_operational_links_use_central_exact_record_binding(): void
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
                    || ($after['record_type'] ?? null) !== 'support_ticket_operational_link'
                    || ! in_array($after['operational_record_type'] ?? null, ['major_incident', 'support_problem'], true)) {
                    throw new InvalidArgumentException('Support operational link binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $incidents = new MajorIncidentLedger();
        $problems = new SupportProblemLedger();
        $operations = new AuthorizedSupportOperationalTicketLinks(
            new SupportOperationalTicketLinkLedger(), $tickets, $incidents, $problems, $guard,
        );
        $ticket = CanonicalIdentifier::generate();
        $incident = CanonicalIdentifier::generate();
        $problem = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $incidents, $problems, $operations, $ticket, $incident,
            $problem, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000032', 'incident', 'Authorized link ticket', 'Details.',
                'requester-32', 'account-32', 'organization-32', 'unit-32', 'provider-32', 'provider-32',
                'support-ticket-key-32', $actor, 'materialize authorized link ticket',
            );
            $incidents->materializeReported(
                $incident, 'INC-000012', 'service:identity', 'P2', 'Identity incident.',
                'Reported.', CanonicalIdentifier::generate(), 'major-incident-key-12', $actor,
                'materialize authorized link incident',
            );
            $problems->materializeIdentified(
                $problem, 'PRB-000012', 'service:identity', 'Identity problem.',
                'Identified.', CanonicalIdentifier::generate(), 'support-problem-key-12', $actor,
                'materialize authorized link problem',
            );
            $operations->linkMajorIncident(
                CanonicalIdentifier::generate(), $ticket, 1, $incident, 'support-link-key-13', $actor,
                'authorized incident link',
            );
            $operations->linkProblem(
                CanonicalIdentifier::generate(), $ticket, 1, $problem, 'support-link-key-14', $actor,
                'authorized problem link',
            );
        });

        self::assertSame(['support_ticket_links.major_incident', 'support_ticket_links.problem'], $guard->operations);
    }
}
