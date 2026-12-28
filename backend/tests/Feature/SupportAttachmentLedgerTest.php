<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportAttachmentLedger;
use App\Application\Support\SupportAttachmentState;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportAttachmentLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_attachment_starts_pending_and_reaches_available_only_with_evidence(): void
    {
        $tickets = new SupportTicketLedger();
        $ledger = new SupportAttachmentLedger();
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $ledger, $ticket, $attachment, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000010', 'service_request', 'Request', 'Details.',
                'requester-10', 'account-10', 'organization-10', 'unit-10', 'provider-10', 'provider-10',
                'support-ticket-key-10', $actor, 'materialize attachment ticket',
            );
            $ledger->materializePendingValidation(
                $attachment, 'ATT-000001', $ticket, 'error.log', 'text/plain', 128,
                'quarantine://attachment-1', 'support-attachment-key-1', $actor, 'quarantine attachment',
            );
            self::assertSame(2, $ledger->transition(
                $attachment, 1, SupportAttachmentState::Available, 'sha256:abc', $actor,
                'validate attachment',
            ));
            self::assertSame('available', DB::table('support_ticket_attachments')
                ->where('id', $attachment->value)->value('state'));
        });
    }

    public function test_attachment_rejects_unsafe_metadata(): void
    {
        $ledger = new SupportAttachmentLedger();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $attachment, $actor): void {
            $ledger->materializePendingValidation(
                $attachment, 'ATT-000002', CanonicalIdentifier::generate(), '../secret.txt', 'text/plain', 128,
                null, 'support-attachment-key-2', $actor, 'reject unsafe attachment',
            );
        });
    }

    public function test_attachment_cannot_become_available_without_storage_and_digest_evidence(): void
    {
        $tickets = new SupportTicketLedger();
        $ledger = new SupportAttachmentLedger();
        $attachment = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $ledger, $attachment, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000012', 'question', 'Attachment source', 'Attachment source.',
                'requester-12', 'account-12', 'organization-12', 'unit-12', 'provider-12', 'provider-12',
                'support-ticket-key-12', $actor, 'materialize attachment source',
            );
            $ledger->materializePendingValidation(
                $attachment, 'ATT-000004', $ticket, 'trace.txt', 'text/plain', 64,
                null, 'support-attachment-key-4', $actor, 'pending attachment',
            );
            $ledger->transition(
                $attachment, 1, SupportAttachmentState::Available, null, $actor,
                'reject incomplete validation',
            );
        });
    }
}
