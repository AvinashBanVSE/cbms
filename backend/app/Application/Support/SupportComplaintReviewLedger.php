<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Persists restricted independent complaint-review bindings without changing the source ticket lifecycle. */
final readonly class SupportComplaintReviewLedger
{
    public function create(
        CanonicalIdentifier $review,
        CanonicalIdentifier $ticket,
        string $complaintReference,
        string $complaintKind,
        string $restrictedQueueReference,
        string $reviewerReference,
        string $accusedActorReference,
        string $conflictFenceReference,
        string $disclosureScopeReference,
        string $reviewPurpose,
        string $independentAuthorityReference,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        $this->requireReference($complaintReference, 80, 'Support complaint reference is unavailable.');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{2,79}$/D', $complaintReference) !== 1
            || ! in_array($complaintKind, ['service_concern', 'security_concern'], true)) {
            throw new InvalidArgumentException('Support complaint review identity is unavailable.');
        }
        foreach ([
            [$restrictedQueueReference, 150, 'Support complaint review queue is unavailable.'],
            [$reviewerReference, 150, 'Support complaint reviewer is unavailable.'],
            [$accusedActorReference, 150, 'Support complaint accused actor is unavailable.'],
            [$conflictFenceReference, 150, 'Support complaint conflict fence is unavailable.'],
            [$disclosureScopeReference, 150, 'Support complaint disclosure scope is unavailable.'],
            [$reviewPurpose, 100, 'Support complaint review purpose is unavailable.'],
            [$independentAuthorityReference, 150, 'Support complaint independent authority is unavailable.'],
        ] as [$value, $max, $message]) {
            $this->requireReference($value, $max, $message);
        }
        if ($reviewerReference === $accusedActorReference) {
            throw new InvalidArgumentException('Support complaint review cannot self-review.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if (! DB::table('support_tickets')->where('id', $ticket->value)->where('ticket_type', 'complaint')->exists()) {
            throw new InvalidArgumentException('Support complaint source ticket is unavailable.');
        }
        $existing = DB::table('support_complaint_reviews')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $review->value || $existing->ticket_id !== $ticket->value
                || $existing->complaint_reference !== $complaintReference || $existing->complaint_kind !== $complaintKind
                || $existing->restricted_queue_reference !== $restrictedQueueReference
                || $existing->reviewer_reference !== $reviewerReference
                || $existing->accused_actor_reference !== $accusedActorReference
                || $existing->conflict_fence_reference !== $conflictFenceReference
                || $existing->disclosure_scope_reference !== $disclosureScopeReference
                || $existing->review_purpose !== $reviewPurpose
                || $existing->independent_authority_reference !== $independentAuthorityReference
                || $existing->actor_reference !== $actor->value || $existing->reason !== $reason) {
                throw new InvalidArgumentException('Support complaint review idempotency binding conflicts.');
            }

            return $review;
        }
        if (DB::table('support_complaint_reviews')->where('id', $review->value)->exists()
            || DB::table('support_complaint_reviews')->where('complaint_reference', $complaintReference)->exists()) {
            throw new InvalidArgumentException('Support complaint review identity already exists.');
        }
        DB::table('support_complaint_reviews')->insert([
            'id' => $review->value, 'ticket_id' => $ticket->value, 'complaint_reference' => $complaintReference,
            'complaint_kind' => $complaintKind, 'restricted_queue_reference' => $restrictedQueueReference,
            'reviewer_reference' => $reviewerReference, 'accused_actor_reference' => $accusedActorReference,
            'conflict_fence_reference' => $conflictFenceReference,
            'disclosure_scope_reference' => $disclosureScopeReference, 'review_purpose' => $reviewPurpose,
            'independent_authority_reference' => $independentAuthorityReference,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => now(),
        ]);

        return $review;
    }

    /** @return array<string,string> */
    public function snapshot(CanonicalIdentifier $review): array
    {
        $this->requireTransaction();
        $row = DB::table('support_complaint_reviews')->where('id', $review->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support complaint review is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_complaint_review',
            'record_id' => DatabaseRow::string($row, 'id'), 'ticket_id' => DatabaseRow::string($row, 'ticket_id'),
            'complaint_reference' => DatabaseRow::string($row, 'complaint_reference'),
            'complaint_kind' => DatabaseRow::string($row, 'complaint_kind'),
            'restricted_queue_reference' => DatabaseRow::string($row, 'restricted_queue_reference'),
            'reviewer_reference' => DatabaseRow::string($row, 'reviewer_reference'),
            'accused_actor_reference' => DatabaseRow::string($row, 'accused_actor_reference'),
            'conflict_fence_reference' => DatabaseRow::string($row, 'conflict_fence_reference'),
            'disclosure_scope_reference' => DatabaseRow::string($row, 'disclosure_scope_reference'),
            'review_purpose' => DatabaseRow::string($row, 'review_purpose'),
            'independent_authority_reference' => DatabaseRow::string($row, 'independent_authority_reference'),
        ];
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support complaint review work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support complaint review idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support complaint review reason is invalid.');
        }
    }
}
