<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeInterface;

/** Applies central authority before service-communication mandates are changed or revalidated. */
final readonly class AuthorizedSupportCommunicationMandateOperations
{
    public function __construct(
        private SupportCommunicationMandateLedger $ledger,
        private SupportTicketLedger $tickets,
        private AuthorityChangeGuard $authority,
    ) {}

    public function grant(
        CanonicalIdentifier $mandate,
        CanonicalIdentifier $ticket,
        string $providerReference,
        string $contextReference,
        string $operationReference,
        string $purpose,
        string $authorizedActorReference,
        string $senderIdentityReference,
        string $contentTemplateReference,
        string $authorizationReference,
        DateTimeInterface $validFrom,
        DateTimeInterface $validUntil,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $before = $this->tickets->snapshot($ticket);
        $this->authority->verify('support_communication_mandates.grant', $actor, $before, [
            ...$before, 'record_family' => 'support', 'record_type' => 'support_communication_mandate',
            'record_id' => $mandate->value, 'ticket_id' => $ticket->value,
            'provider_reference' => $providerReference, 'context_reference' => $contextReference,
            'operation_reference' => $operationReference, 'purpose' => $purpose,
            'sender_identity_reference' => $senderIdentityReference,
            'content_template_reference' => $contentTemplateReference,
            'authorization_reference' => $authorizationReference,
            'valid_from' => $validFrom->format(DATE_ATOM), 'valid_until' => $validUntil->format(DATE_ATOM),
            'revision' => 1,
        ], $reason);

        return $this->ledger->grant(
            $mandate, $ticket, $providerReference, $contextReference, $operationReference, $purpose,
            $authorizedActorReference, $senderIdentityReference, $contentTemplateReference,
            $authorizationReference, $validFrom, $validUntil, $idempotencyKey, $actor, $reason,
        );
    }

    public function revoke(CanonicalIdentifier $mandate, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        $before = $this->ledger->snapshot($mandate);
        $this->authority->verify('support_communication_mandates.revoke', $actor, $before, [
            ...$before, 'revoked_at' => now()->toISOString(), 'revision' => $expectedRevision + 1,
        ], $reason);

        return $this->ledger->revoke($mandate, $expectedRevision, $actor, $reason);
    }

    /** @return array<string,string|int|null> */
    public function assertUsable(CanonicalIdentifier $mandate, CanonicalIdentifier $ticket,
        string $providerReference, string $contextReference, string $operationReference,
        string $purpose, string $senderIdentityReference, string $contentTemplateReference,
        CanonicalIdentifier $actor, string $reason, ?DateTimeInterface $at = null): array
    {
        $before = $this->ledger->snapshot($mandate);
        $this->authority->verify('support_communication_mandates.use', $actor, $before, [
            ...$before, 'ticket_id' => $ticket->value, 'provider_reference' => $providerReference,
            'context_reference' => $contextReference, 'operation_reference' => $operationReference,
            'purpose' => $purpose, 'sender_identity_reference' => $senderIdentityReference,
            'content_template_reference' => $contentTemplateReference,
        ], $reason);

        return $this->ledger->assertUsable(
            $mandate, $ticket, $providerReference, $contextReference, $operationReference,
            $purpose, $senderIdentityReference, $contentTemplateReference, $at,
        );
    }
}
