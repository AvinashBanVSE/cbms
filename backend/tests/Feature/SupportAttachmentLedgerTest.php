<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportAttachmentLedger;
use App\Application\Support\SupportAttachmentState;
use App\Application\Support\SupportAttachmentValidationEvidenceLedger;
use App\Application\Support\SupportAttachmentValidationOutcome;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportAttachmentLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_attachment_starts_pending_and_reaches_available_only_with_evidence(): void
    {
        $tickets = new SupportTicketLedger;
        $ledger = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $ledger, $evidence, $ticket, $attachment, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000010', 'service_request', 'Request', 'Details.',
                'requester-10', 'account-10', 'organization-10', 'unit-10', 'provider-10', 'provider-10',
                'support-ticket-key-10', $actor, 'materialize attachment ticket',
            );
            $ledger->materializePendingValidation(
                $attachment, 'ATT-000001', $ticket, 'error.log', 'text/plain', 128,
                'quarantine:attachment-1', 'support-attachment-key-1', $actor, 'quarantine attachment',
            );
            $evidence->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'error.log', 'text/plain', 128, 'sha256:abc',
                SupportAttachmentValidationOutcome::Clear, 'scanner-1', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-1', $actor, 'record clear attachment validation',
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
        $ledger = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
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

    public function test_attachment_rejects_control_characters_in_declared_content_type(): void
    {
        $ledger = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $attachment, $actor): void {
            $ledger->materializePendingValidation(
                $attachment, 'ATT-000003', CanonicalIdentifier::generate(), 'trace.txt', "text/plain\r\nX-Unsafe: 1", 128,
                null, 'support-attachment-key-3', $actor, 'reject unsafe declared content type',
            );
        });
    }

    public function test_attachment_rejects_url_shaped_storage_references(): void
    {
        $tickets = new SupportTicketLedger;
        $ledger = new SupportAttachmentLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectExceptionMessage('Object storage reference unavailable');
        DB::transaction(function () use ($tickets, $ledger, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000019', 'question', 'Storage reference', 'Details.',
                'requester-19', 'account-19', 'organization-19', 'unit-19', 'provider-19', 'provider-19',
                'support-attachment-ticket-key-19', $actor, 'materialize storage reference ticket',
            );
            $ledger->materializePendingValidation(
                CanonicalIdentifier::generate(), 'ATT-000025', $ticket, 'trace.txt', 'text/plain', 64,
                'https://public.example/attachment-25', 'support-attachment-key-26', $actor,
                'reject URL-shaped storage reference',
            );
        });
    }

    public function test_attachment_cannot_become_available_without_storage_and_digest_evidence(): void
    {
        $tickets = new SupportTicketLedger;
        $ledger = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $attachment = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $ledger, $evidence, $attachment, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000012', 'question', 'Attachment source', 'Attachment source.',
                'requester-12', 'account-12', 'organization-12', 'unit-12', 'provider-12', 'provider-12',
                'support-ticket-key-12', $actor, 'materialize attachment source',
            );
            $ledger->materializePendingValidation(
                $attachment, 'ATT-000004', $ticket, 'trace.txt', 'text/plain', 64,
                null, 'support-attachment-key-4', $actor, 'pending attachment',
            );
            $evidence->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'trace.txt', 'text/plain', 64, 'sha256:def',
                SupportAttachmentValidationOutcome::Unavailable, 'scanner-4', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-4', $actor, 'record unavailable attachment validation',
            );
            $ledger->transition(
                $attachment, 1, SupportAttachmentState::Available, null, $actor,
                'reject incomplete validation',
            );
        });
    }

    public function test_ticket_rejects_an_eleventh_attachment(): void
    {
        $tickets = new SupportTicketLedger;
        $ledger = new SupportAttachmentLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectExceptionMessage('attachment limit');
        DB::transaction(function () use ($tickets, $ledger, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000015', 'question', 'Attachment limit', 'Details.',
                'requester-15', 'account-15', 'organization-15', 'unit-15', 'provider-15', 'provider-15',
                'support-attachment-ticket-key-15', $actor, 'materialize attachment limit ticket',
            );

            for ($index = 1; $index <= 10; $index++) {
                $ledger->materializePendingValidation(
                    CanonicalIdentifier::generate(), 'ATT-0000'.(10 + $index), $ticket,
                    'trace-'.$index.'.txt', 'text/plain', 64, 'quarantine:attachment-'.$index,
                    'support-attachment-key-'.$index, $actor, 'add bounded attachment',
                );
            }

            $ledger->materializePendingValidation(
                CanonicalIdentifier::generate(), 'ATT-000021', $ticket, 'trace-11.txt', 'text/plain', 64,
                'quarantine:attachment-11', 'support-attachment-key-11', $actor, 'reject excess attachment',
            );
        });
    }

    public function test_attachment_cannot_receive_scanner_evidence_after_becoming_available(): void
    {
        $tickets = new SupportTicketLedger;
        $attachments = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectExceptionMessage('exact attachment revision');
        DB::transaction(function () use ($tickets, $attachments, $evidence, $ticket, $attachment, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000016', 'question', 'Evidence lifecycle', 'Details.',
                'requester-16', 'account-16', 'organization-16', 'unit-16', 'provider-16', 'provider-16',
                'support-attachment-ticket-key-16', $actor, 'materialize evidence lifecycle ticket',
            );
            $attachments->materializePendingValidation(
                $attachment, 'ATT-000022', $ticket, 'trace.txt', 'text/plain', 64,
                'quarantine:attachment-22', 'support-attachment-key-22', $actor, 'quarantine lifecycle attachment',
            );
            $evidence->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'trace.txt', 'text/plain', 64, 'sha256:mno',
                SupportAttachmentValidationOutcome::Clear, 'scanner-22', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-22', $actor, 'record lifecycle evidence',
            );
            $attachments->transition(
                $attachment, 1, SupportAttachmentState::Available, 'sha256:mno', $actor,
                'make lifecycle attachment available',
            );
            $evidence->record(
                CanonicalIdentifier::generate(), $attachment, 2, 'trace.txt', 'text/plain', 64, 'sha256:mno',
                SupportAttachmentValidationOutcome::Clear, 'scanner-22', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-23', $actor, 'reject post-availability evidence',
            );
        });
    }
}
