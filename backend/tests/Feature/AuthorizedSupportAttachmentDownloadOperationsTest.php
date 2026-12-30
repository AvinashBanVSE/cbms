<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageAdapter;
use App\Application\Storage\ObjectStorageAdapterDefinition;
use App\Application\Storage\ObjectStorageCapability;
use App\Application\Storage\ObjectStorageCapabilityGuard;
use App\Application\Storage\ObjectStorageOperationResult;
use App\Application\Storage\ObjectStorageOperationState;
use App\Application\Storage\ObjectStoragePutRequest;
use App\Application\Storage\ObjectStorageReference;
use App\Application\Storage\ObjectStorageRetrievalCoordinator;
use App\Application\Support\AuthorizedSupportAttachmentDownloadOperations;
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

final class AuthorizedSupportAttachmentDownloadOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_available_attachment_with_exact_ticket_binding_retrieves_storage(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $attachments = new SupportAttachmentLedger;
        $evidence = new SupportAttachmentValidationEvidenceLedger;
        $adapter = new class implements ObjectStorageAdapter
        {
            public function definition(): ObjectStorageAdapterDefinition
            {
                return new ObjectStorageAdapterDefinition('test', 1, [
                    ObjectStorageCapability::Retrieve,
                    ObjectStorageCapability::Integrity,
                    ObjectStorageCapability::OutcomeReconciliation,
                ]);
            }

            public function put(ObjectStoragePutRequest $request): ObjectStorageOperationResult
            {
                throw new InvalidArgumentException('not a put');
            }

            public function inspect(ObjectStorageReference $reference): ObjectStorageOperationResult
            {
                return new ObjectStorageOperationResult(
                    ObjectStorageOperationState::Committed, $reference, CanonicalIdentifier::generate(),
                );
            }

            public function reconcile(ObjectStorageReference $reference): ObjectStorageOperationResult
            {
                return $this->inspect($reference);
            }

            public function remove(ObjectStorageReference $reference): ObjectStorageOperationResult
            {
                throw new InvalidArgumentException('not a remove');
            }
        };
        $retrieval = new ObjectStorageRetrievalCoordinator(
            $adapter,
            new class implements ObjectStorageAccessAuthorizer
            {
                public function authorize(ObjectStorageAccessRequest $request): void {}
            },
            new ObjectStorageCapabilityGuard,
        );
        $authority = new class implements AuthorityChangeGuard
        {
            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                if ($operation !== 'support_attachments.download'
                    || ($after['ticket_id'] ?? null) === null
                    || ($after['purpose'] ?? null) !== 'support.attachment.download') {
                    throw new InvalidArgumentException('Support attachment download binding unavailable.');
                }
            }
        };
        $operations = new AuthorizedSupportAttachmentDownloadOperations($attachments, $authority, $retrieval);

        DB::transaction(function () use ($tickets, $attachments, $evidence, $ticket, $attachment, $actor, $operations): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000017', 'question', 'Download ticket', 'Details.',
                'requester-17', 'account-17', 'organization-17', 'unit-17', 'provider-17', 'provider-17',
                'support-download-ticket-key-17', $actor, 'materialize download ticket',
            );
            $attachments->materializePendingValidation(
                $attachment, 'ATT-000023', $ticket, 'trace.txt', 'text/plain', 64,
                'quarantine:attachment-23', 'support-attachment-key-23', $actor, 'quarantine download attachment',
            );
            $evidence->record(
                CanonicalIdentifier::generate(), $attachment, 1, 'trace.txt', 'text/plain', 64, 'sha256:pqr',
                SupportAttachmentValidationOutcome::Clear, 'scanner-23', 'v1', CarbonImmutable::now(),
                'support-attachment-validation-key-24', $actor, 'record downloadable attachment evidence',
            );
            $attachments->transition(
                $attachment, 1, SupportAttachmentState::Available, 'sha256:pqr', $actor,
                'make downloadable attachment available',
            );

            $result = $operations->retrieve($attachment, $ticket, $actor, 'download exact attachment');
            self::assertSame('quarantine:attachment-23', $result->reference->key());
        });
    }

    public function test_unvalidated_attachment_is_not_retrievable(): void
    {
        $ticket = CanonicalIdentifier::generate();
        $attachment = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $attachments = new SupportAttachmentLedger;
        $operations = new AuthorizedSupportAttachmentDownloadOperations(
            $attachments,
            $this->createMock(AuthorityChangeGuard::class),
            new ObjectStorageRetrievalCoordinator(
                $this->createMock(ObjectStorageAdapter::class),
                $this->createMock(ObjectStorageAccessAuthorizer::class),
                new ObjectStorageCapabilityGuard,
            ),
        );

        $this->expectExceptionMessage('unavailable for download');
        DB::transaction(function () use ($tickets, $attachments, $ticket, $attachment, $actor, $operations): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000018', 'question', 'Unvalidated download', 'Details.',
                'requester-18', 'account-18', 'organization-18', 'unit-18', 'provider-18', 'provider-18',
                'support-download-ticket-key-18', $actor, 'materialize unvalidated download ticket',
            );
            $attachments->materializePendingValidation(
                $attachment, 'ATT-000024', $ticket, 'trace.txt', 'text/plain', 64,
                'quarantine:attachment-24', 'support-attachment-key-25', $actor, 'quarantine unvalidated attachment',
            );
            $operations->retrieve($attachment, $ticket, $actor, 'reject unvalidated download');
        });
    }
}
