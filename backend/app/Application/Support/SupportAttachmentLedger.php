<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Storage\ObjectStorageFileName;
use App\Application\Storage\ObjectStorageReference;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists quarantined attachment metadata and lifecycle; it has no storage or download capability. */
final readonly class SupportAttachmentLedger
{
    private const MAX_ATTACHMENTS_PER_TICKET = 10;

    private const MAX_BYTES_PER_ATTACHMENT = 10485760;

    public function __construct(private SupportAttachmentLifecycle $lifecycle = new SupportAttachmentLifecycle) {}

    public function materializePendingValidation(
        CanonicalIdentifier $attachment,
        string $attachmentReference,
        CanonicalIdentifier $ticket,
        string $filename,
        string $declaredContentType,
        int $byteSize,
        ?string $storageReference,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($attachmentReference, 80, 'Support attachment reference is unavailable.');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{2,79}$/D', $attachmentReference) !== 1
            || $declaredContentType === '' || trim($declaredContentType) !== $declaredContentType
            || mb_strlen($declaredContentType) > 150 || preg_match('/[\r\n\x00]/', $declaredContentType)
            || $byteSize < 1 || $byteSize > self::MAX_BYTES_PER_ATTACHMENT) {
            throw new InvalidArgumentException('Support attachment metadata is unavailable.');
        }
        ObjectStorageFileName::fromString($filename);
        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null) {
            throw new InvalidArgumentException('Support attachment requires an eligible support ticket.');
        }
        if ($storageReference !== null) {
            $this->requireReference($storageReference, 255, 'Support attachment storage reference is unavailable.');
            ObjectStorageReference::fromKey($storageReference);
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $existing = DB::table('support_ticket_attachments')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $attachment->value || $existing->ticket_id !== $ticket->value
                || $existing->attachment_reference !== $attachmentReference || $existing->filename !== $filename
                || $existing->declared_content_type !== $declaredContentType || DatabaseRow::integer($existing, 'byte_size') !== $byteSize
                || DatabaseRow::nullableString($existing, 'storage_reference') !== $storageReference) {
                throw new InvalidArgumentException('Support attachment idempotency binding conflicts.');
            }

            return;
        }
        if (! in_array(DatabaseRow::string($ticketRow, 'state'), [
            SupportTicketState::Submitted->value,
            SupportTicketState::InProgress->value,
            SupportTicketState::AwaitingCustomer->value,
            SupportTicketState::AwaitingExternal->value,
            SupportTicketState::Resolved->value,
        ], true)) {
            throw new InvalidArgumentException('Support attachment requires an eligible support ticket.');
        }
        if (DB::table('support_ticket_attachments')->where('ticket_id', $ticket->value)->count()
            >= self::MAX_ATTACHMENTS_PER_TICKET) {
            throw new InvalidArgumentException('Support ticket attachment limit is unavailable.');
        }
        if (DB::table('support_ticket_attachments')->where('id', $attachment->value)->exists()
            || DB::table('support_ticket_attachments')->where('attachment_reference', $attachmentReference)->exists()) {
            throw new InvalidArgumentException('Support attachment identity already exists.');
        }
        $now = now();
        DB::table('support_ticket_attachments')->insert([
            'id' => $attachment->value, 'ticket_id' => $ticket->value,
            'attachment_reference' => $attachmentReference, 'filename' => $filename,
            'declared_content_type' => $declaredContentType, 'byte_size' => $byteSize,
            'storage_reference' => $storageReference, 'content_digest' => null,
            'state' => SupportAttachmentState::PendingValidation->value, 'revision' => 1,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($attachment->value, 1, null, SupportAttachmentState::PendingValidation->value,
            $actor, $reason, $this->historySnapshot($attachment->value, $ticket->value,
                $attachmentReference, $filename, $declaredContentType, $byteSize,
                SupportAttachmentState::PendingValidation->value, 1));
    }

    public function transition(
        CanonicalIdentifier $attachment,
        int $expectedRevision,
        SupportAttachmentState $next,
        ?string $contentDigest,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        if ($contentDigest !== null) {
            $this->requireReference($contentDigest, 128, 'Support attachment digest is unavailable.');
        }
        $row = DB::table('support_ticket_attachments')->where('id', $attachment->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Support attachment is unavailable or stale.');
        }
        $rowId = DatabaseRow::string($row, 'id');
        $rowTicket = DatabaseRow::string($row, 'ticket_id');
        $rowReference = DatabaseRow::string($row, 'attachment_reference');
        $rowFilename = DatabaseRow::string($row, 'filename');
        $rowContentType = DatabaseRow::string($row, 'declared_content_type');
        $rowSize = DatabaseRow::integer($row, 'byte_size');
        $rowStorage = DatabaseRow::nullableString($row, 'storage_reference');
        $rowDigest = DatabaseRow::nullableString($row, 'content_digest');
        $current = SupportAttachmentState::tryFrom(DatabaseRow::string($row, 'state'));
        if ($current === null) {
            throw new InvalidArgumentException('Support attachment transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        if ($next === SupportAttachmentState::Available && $contentDigest === null) {
            throw new InvalidArgumentException('Available support attachment requires content evidence.');
        }
        if ($next === SupportAttachmentState::Available && $rowStorage === null) {
            throw new InvalidArgumentException('Available support attachment requires quarantined storage.');
        }
        if ($next === SupportAttachmentState::Available) {
            $evidence = DB::table('support_attachment_validation_evidence')
                ->where('attachment_id', $rowId)->where('attachment_revision', $expectedRevision)
                ->where('scan_outcome', SupportAttachmentValidationOutcome::Clear->value)
                ->where('content_digest', $contentDigest)->latest('checked_at')->first();
            if ($evidence === null || DatabaseRow::string($evidence, 'actual_filename') !== $rowFilename
                || DatabaseRow::string($evidence, 'actual_content_type') !== $rowContentType
                || DatabaseRow::integer($evidence, 'actual_byte_size') !== $rowSize) {
                throw new InvalidArgumentException('Available support attachment requires matching validation evidence.');
            }
        }
        $revision = $expectedRevision + 1;
        $this->history($rowId, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot($rowId, $rowTicket, $rowReference,
                $rowFilename, $rowContentType, $rowSize,
                $next->value, $revision));
        DB::table('support_ticket_attachments')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision,
            'content_digest' => $contentDigest ?? $rowDigest,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $attachment): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_attachments')->where('id', $attachment->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support attachment is unavailable.');
        }
        $rowId = DatabaseRow::string($row, 'id');

        return ['record_family' => 'support', 'record_type' => 'support_attachment',
            'record_id' => $rowId, 'ticket_id' => DatabaseRow::string($row, 'ticket_id'),
            'attachment_reference' => DatabaseRow::string($row, 'attachment_reference'), 'state' => DatabaseRow::string($row, 'state'),
            'storage_reference' => DatabaseRow::nullableString($row, 'storage_reference'),
            'revision' => DatabaseRow::integer($row, 'revision')];
    }

    /** @return array<string,string|int> */
    private function historySnapshot(string $id, string $ticket, string $reference, string $filename,
        string $contentType, int $size, string $state, int $revision): array
    {
        return ['id' => $id, 'ticket_id' => $ticket, 'attachment_reference' => $reference,
            'filename' => $filename, 'declared_content_type' => $contentType,
            'byte_size' => $size, 'state' => $state, 'revision' => $revision];
    }

    /** @param array<string,string|int> $snapshot */
    private function history(string $attachment, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support attachment history is unavailable.', previous: $exception);
        }
        DB::table('support_ticket_attachment_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attachment_id' => $attachment,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support attachment work requires its owning transaction.');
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
            throw new InvalidArgumentException('Support attachment idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support attachment operation reason is invalid.');
        }
    }
}
