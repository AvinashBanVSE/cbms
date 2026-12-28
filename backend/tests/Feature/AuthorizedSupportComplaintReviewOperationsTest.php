<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportComplaintReviewOperations;
use App\Application\Support\SupportComplaintReviewLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportComplaintReviewOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_complaint_review_creation_and_read_use_central_authority(): void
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
                    || ($after['record_type'] ?? null) !== 'support_complaint_review'
                    || ($after['reviewer_reference'] ?? null) === ($after['accused_actor_reference'] ?? null)) {
                    throw new InvalidArgumentException('Support complaint review binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportComplaintReviewOperations(new SupportComplaintReviewLedger(), $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $review = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $review, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000092', 'complaint', 'Authorized complaint', 'Details.',
                'requester-92', 'account-92', 'organization-92', 'unit-92', 'provider-92', 'provider-92',
                'support-ticket-key-92', $actor, 'materialize authorized complaint',
            );
            $operations->create(
                $review, $ticket, 'CMP-000003', 'service_concern', 'restricted-queue-92', 'reviewer-92',
                'accused-92', 'conflict-fence-92', 'scope-92', 'independent.complaint.review',
                'authority-92', 'support-review-key-92', $actor, 'create authorized complaint review',
            );
            $operations->snapshot($review, $actor, 'read restricted complaint review');
        });

        self::assertSame([
            'support_complaint_reviews.create', 'support_complaint_reviews.read',
        ], $guard->operations);
    }
}
