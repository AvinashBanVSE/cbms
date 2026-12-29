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

final class SupportAttachmentValidationEvidenceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_validation_evidence_is_idempotent_and_bound_to_exact_revision(): void
    {
        $tickets = new SupportTicketLedger;
        $attachments = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $evidenceId = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $attachments, $evidence, $ticket, $attachment, $evidenceId, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000013', 'question', 'Evidence ticket', 'Details.',
                'requester-13', 'account-13', 'organization-13', 'unit-13', 'provider-13', 'provider-13',
                'support-ticket-key-13', $actor, 'materialize evidence ticket',
            );
            $attachments->materializePendingValidation(
                $attachment, 'ATT-000005', $ticket, 'trace.txt', 'text/plain', 64,
                'quarantine://attachment-5', 'support-attachment-key-5', $actor, 'quarantine evidence attachment',
            );
            $arguments = [
                $evidenceId, $attachment, 1, 'trace.txt', 'text/plain', 64, 'sha256:ghi',
                SupportAttachmentValidationOutcome::Clear, 'scanner-5', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-5', $actor, 'record clear evidence',
            ];
            $evidence->record(...$arguments);
            $evidence->record(...$arguments);

            self::assertSame(1, DB::table('support_attachment_validation_evidence')->count());
        });
    }

    public function test_non_clear_evidence_cannot_make_attachment_available(): void
    {
        $tickets = new SupportTicketLedger;
        $attachments = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $attachments, $evidence, $ticket, $attachment, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000014', 'question', 'Malware ticket', 'Details.',
                'requester-14', 'account-14', 'organization-14', 'unit-14', 'provider-14', 'provider-14',
                'support-ticket-key-14', $actor, 'materialize malware ticket',
            );
            $attachments->materializePendingValidation(
                $attachment, 'ATT-000006', $ticket, 'malware.txt', 'text/plain', 64,
                'quarantine://attachment-6', 'support-attachment-key-6', $actor, 'quarantine malware attachment',
            );
            $evidence->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'malware.txt', 'text/plain', 64, 'sha256:jkl',
                SupportAttachmentValidationOutcome::Malicious, 'scanner-6', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-6', $actor, 'record malicious evidence',
            );
            $attachments->transition(
                $attachment, 1, SupportAttachmentState::Available, 'sha256:jkl',
                $actor, 'reject malicious attachment',
            );
        });
    }
}
