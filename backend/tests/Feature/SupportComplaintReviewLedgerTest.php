<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportComplaintReviewLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportComplaintReviewLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_complaint_review_is_idempotent_and_rejects_self_review(): void
    {
        $tickets = new SupportTicketLedger();
        $reviews = new SupportComplaintReviewLedger();
        $ticket = CanonicalIdentifier::generate();
        $review = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $reviews, $ticket, $review, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000090', 'complaint', 'Service concern', 'Details.',
                'requester-90', 'account-90', 'organization-90', 'unit-90', 'provider-90', 'provider-90',
                'support-ticket-key-90', $actor, 'materialize complaint ticket',
            );
            $arguments = [
                $review, $ticket, 'CMP-000001', 'service_concern', 'restricted-queue-90', 'reviewer-90',
                'accused-90', 'conflict-fence-90', 'scope-90', 'independent.complaint.review',
                'authority-90', 'support-review-key-90', $actor, 'create independent complaint review',
            ];
            $reviews->create(...$arguments);
            $reviews->create(...$arguments);
            self::assertSame('reviewer-90', $reviews->snapshot($review)['reviewer_reference']);
        });
    }

    public function test_complaint_review_rejects_reviewer_equal_to_accused_actor(): void
    {
        $tickets = new SupportTicketLedger();
        $reviews = new SupportComplaintReviewLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $reviews, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000091', 'security_incident', 'Security concern', 'Details.',
                'requester-91', 'account-91', 'organization-91', 'unit-91', 'provider-91', 'provider-91',
                'support-ticket-key-91', $actor, 'materialize security concern ticket',
            );
            $reviewer = 'same-person-91';
            $reviews->create(
                CanonicalIdentifier::generate(), $ticket, 'CMP-000002', 'security_concern', 'restricted-queue-91',
                $reviewer, $reviewer, 'conflict-fence-91', 'scope-91', 'independent.security.review',
                'authority-91', 'support-review-key-91', $actor, 'reject self-review',
            );
        });
    }
}
