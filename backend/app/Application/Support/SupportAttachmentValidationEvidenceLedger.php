<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Storage\ObjectStorageFileName;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Persists scanner-backed attachment observations without exposing content or enabling downloads. */
final readonly class SupportAttachmentValidationEvidenceLedger
{
    private const MAX_BYTES_PER_ATTACHMENT = 10485760;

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
        $this->requireTransaction();
        if ($attachmentRevision < 1 || $actualByteSize < 1 || $actualByteSize > self::MAX_BYTES_PER_ATTACHMENT) {
            throw new InvalidArgumentException('Support attachment validation evidence is unavailable.');
        }
        ObjectStorageFileName::fromString($actualFilename);
        $this->requireReference($actualContentType, 150, 'Support attachment actual content type is unavailable.');
        $this->requireReference($contentDigest, 128, 'Support attachment content digest is unavailable.');
        $this->requireReference($scannerReference, 150, 'Support attachment scanner reference is unavailable.');
        $this->requireReference($scannerVersion, 80, 'Support attachment scanner version is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $attachmentRow = DB::table('support_ticket_attachments')->where('id', $attachment->value)
            ->lockForUpdate()->first();
        if ($attachmentRow === null || DatabaseRow::integer($attachmentRow, 'revision') !== $attachmentRevision
            || ! in_array(DatabaseRow::string($attachmentRow, 'state'), [
                SupportAttachmentState::PendingValidation->value,
                SupportAttachmentState::Quarantined->value,
            ], true)) {
            throw new InvalidArgumentException('Support attachment validation requires an exact attachment revision.');
        }

        $existing = DB::table('support_attachment_validation_evidence')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $evidence->value || $existing->attachment_id !== $attachment->value
                || DatabaseRow::integer($existing, 'attachment_revision') !== $attachmentRevision
                || $existing->actual_filename !== $actualFilename
                || $existing->actual_content_type !== $actualContentType
                || DatabaseRow::integer($existing, 'actual_byte_size') !== $actualByteSize
                || $existing->content_digest !== $contentDigest
                || $existing->scan_outcome !== $outcome->value
                || $existing->scanner_reference !== $scannerReference
                || $existing->scanner_version !== $scannerVersion
                || $existing->actor_reference !== $actor->value || $existing->reason !== $reason) {
                throw new InvalidArgumentException('Support attachment validation idempotency binding conflicts.');
            }

            return $evidence;
        }
        if (DB::table('support_attachment_validation_evidence')->where('id', $evidence->value)->exists()) {
            throw new InvalidArgumentException('Support attachment validation evidence identity already exists.');
        }

        DB::table('support_attachment_validation_evidence')->insert([
            'id' => $evidence->value, 'attachment_id' => $attachment->value,
            'attachment_revision' => $attachmentRevision, 'actual_filename' => $actualFilename,
            'actual_content_type' => $actualContentType, 'actual_byte_size' => $actualByteSize,
            'content_digest' => $contentDigest, 'scan_outcome' => $outcome->value,
            'scanner_reference' => $scannerReference, 'scanner_version' => $scannerVersion,
            'checked_at' => $checkedAt, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason,
        ]);

        return $evidence;
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support attachment validation requires its owning transaction.');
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
            throw new InvalidArgumentException('Support attachment validation idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support attachment validation reason is invalid.');
        }
    }
}
