<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeInterface;

/** Applies central authority and exact attachment binding before scanner evidence is persisted. */
final readonly class AuthorizedSupportAttachmentValidationOperations
{
    public function __construct(
        private SupportAttachmentValidationEvidenceLedger $ledger,
        private SupportAttachmentLedger $attachments,
        private AuthorityChangeGuard $authority,
    ) {}

    public function record(
        CanonicalIdentifier $evidence,
        CanonicalIdentifier $attachment,
        int $attachmentRevision,
        string $actualFilename,
        string $actualContentType,
        int $actualByteSize,
        string $contentDigest,
        SupportAttachmentValidationOutcome $outcome,
        string $scannerReference,
        string $scannerVersion,
        DateTimeInterface $checkedAt,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $before = $this->attachments->snapshot($attachment);
        $this->authority->verify('support_attachments.validate', $actor, $before, [
            ...$before,
            'record_family' => 'support', 'record_type' => 'support_attachment_validation_evidence',
            'record_id' => $evidence->value, 'attachment_id' => $attachment->value,
            'attachment_revision' => $attachmentRevision, 'scan_outcome' => $outcome->value,
            'scanner_reference' => $scannerReference, 'scanner_version' => $scannerVersion,
        ], $reason);

        return $this->ledger->record(
            $evidence, $attachment, $attachmentRevision, $actualFilename, $actualContentType,
            $actualByteSize, $contentDigest, $outcome, $scannerReference, $scannerVersion,
            $checkedAt, $idempotencyKey, $actor, $reason,
        );
    }
}
