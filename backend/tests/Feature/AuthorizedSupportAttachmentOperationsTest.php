<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportAttachmentOperations;
use App\Application\Support\AuthorizedSupportAttachmentValidationOperations;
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

final class AuthorizedSupportAttachmentOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_attachment_operations_use_exact_support_binding(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                $expectedType = $operation === 'support_attachments.validate'
                    ? 'support_attachment_validation_evidence' : 'support_attachment';
                if (($operation === 'support_attachments.create'
                        && (($before['record_family'] ?? null) !== 'support'
                            || ($before['record_type'] ?? null) !== 'support_ticket'))
                    || ($after['record_family'] ?? null) !== 'support'
                    || ($after['record_type'] ?? null) !== $expectedType) {
                    throw new InvalidArgumentException('Support attachment binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger;
        $operations = new AuthorizedSupportAttachmentOperations(new SupportAttachmentLedger, $guard);
        $validation = new AuthorizedSupportAttachmentValidationOperations(
            new SupportAttachmentValidationEvidenceLedger, new SupportAttachmentLedger, $guard,
        );
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $validation, $ticket, $attachment, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000011', 'question', 'Question', 'Details.',
                'requester-11', 'account-11', 'organization-11', 'unit-11', 'provider-11', 'provider-11',
                'support-ticket-key-11', $actor, 'materialize attachment source',
            );
            $operations->create(
                $attachment, 'ATT-000003', $ticket, 'trace.txt', 'text/plain', 64,
                'quarantine://attachment-3', 'support-attachment-key-3', $actor, 'authorized attachment create',
            );
            $validation->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'trace.txt', 'text/plain', 64, 'sha256:def',
                SupportAttachmentValidationOutcome::Clear, 'scanner-3', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-3', $actor, 'authorized attachment validation evidence',
            );
            $operations->transition(
                $attachment, 1, SupportAttachmentState::Available, 'sha256:def', $actor,
                'authorized attachment validation',
            );
        });

        self::assertSame([
            'support_attachments.create', 'support_attachments.validate', 'support_attachments.transition',
        ], $guard->operations);
    }
}
