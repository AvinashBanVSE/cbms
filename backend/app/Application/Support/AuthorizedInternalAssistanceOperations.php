<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority and exact source-ticket binding before IAR mutation. */
final readonly class AuthorizedInternalAssistanceOperations
{
    public function __construct(
        private InternalAssistanceRequestLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    public function create(
        CanonicalIdentifier $request,
        string $requestReference,
        CanonicalIdentifier $sourceTicket,
        string $submittingDeskReference,
        string $receivingDeskReference,
        string $purpose,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->authority->verify('support_iar.create', $actor, [], [
            'record_family' => 'support', 'record_type' => 'internal_assistance_request',
            'record_id' => $request->value, 'request_reference' => $requestReference,
            'source_ticket_id' => $sourceTicket->value,
            'submitting_desk_reference' => $submittingDeskReference,
            'receiving_desk_reference' => $receivingDeskReference, 'purpose' => $purpose,
            'state' => InternalAssistanceRequestState::Submitted->value, 'revision' => 1,
        ], $reason);
        $this->ledger->materializeSubmitted(
            $request, $requestReference, $sourceTicket, $submittingDeskReference,
            $receivingDeskReference, $purpose, $idempotencyKey, $actor, $reason,
        );
    }

    public function transition(
        CanonicalIdentifier $request,
        int $expectedRevision,
        InternalAssistanceRequestState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $before = $this->ledger->snapshot($request);
        $this->authority->verify('support_iar.transition', $actor, $before, [
            ...$before, 'state' => $next->value, 'revision' => $expectedRevision + 1,
        ], $reason);

        return $this->ledger->transition($request, $expectedRevision, $next, $actor, $reason);
    }
}
