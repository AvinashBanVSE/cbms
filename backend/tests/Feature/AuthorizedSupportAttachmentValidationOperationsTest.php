<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportAttachmentValidationOperations;
use App\Application\Support\SupportAttachmentLedger;
use App\Application\Support\SupportAttachmentValidationEvidenceLedger;
use App\Application\Support\SupportAttachmentValidationOutcome;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportAttachmentValidationOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_validation_evidence_uses_central_authority_and_exact_attachment_binding(): void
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
                    || ($after['record_type'] ?? null) !== 'support_attachment_validation_evidence'
                    || ($after['attachment_id'] ?? null) === null) {
                    throw new InvalidArgumentException('Support attachment validation binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $attachments = new SupportAttachmentLedger();
        $operations = new AuthorizedSupportAttachmentValidationOperations(
            new SupportAttachmentValidationEvidenceLedger(), $attachments, $guard,
        );
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $attachments, $operations, $ticket, $attachment, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000015', 'question', 'Authorized evidence ticket', 'Details.',
                'requester-15', 'account-15', 'organization-15', 'unit-15', 'provider-15', 'provider-15',
                'support-ticket-key-15', $actor, 'materialize authorized evidence ticket',
            );
            $attachments->materializePendingValidation(
                $attachment, 'ATT-000007', $ticket, 'trace.txt', 'text/plain', 64,
                'quarantine://attachment-7', 'support-attachment-key-7', $actor, 'quarantine authorized evidence',
            );
            $operations->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'trace.txt', 'text/plain', 64, 'sha256:mno',
                SupportAttachmentValidationOutcome::Clear, 'scanner-7', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-7', $actor, 'record authorized clear evidence',
            );
        });

        self::assertSame(['support_attachments.validate'], $guard->operations);
    }
}
