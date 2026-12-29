<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Storage\ObjectStorageFileName;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists quarantined attachment metadata and lifecycle; it has no storage or download capability. */
final readonly class SupportAttachmentLedger
{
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
            || $byteSize < 1 || $byteSize > 10485760) {
            throw new InvalidArgumentException('Support attachment metadata is unavailable.');
        }
        ObjectStorageFileName::fromString($filename);
        if (! DB::table('support_tickets')->where('id', $ticket->value)->exists()) {
            throw new InvalidArgumentException('Support attachment ticket binding is unavailable.');
        }
        if ($storageReference !== null) {
            $this->requireReference($storageReference, 255, 'Support attachment storage reference is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $existing = DB::table('support_ticket_attachments')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $attachment->value || $existing->ticket_id !== $ticket->value
                || $existing->attachment_reference !== $attachmentReference || $existing->filename !== $filename
                || $existing->declared_content_type !== $declaredContentType || (int) $existing->byte_size !== $byteSize
                || $existing->storage_reference !== $storageReference) {
                throw new InvalidArgumentException('Support attachment idempotency binding conflicts.');
            }

            return;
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
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Support attachment is unavailable or stale.');
        }
        $current = SupportAttachmentState::tryFrom((string) $row->state);
        if ($current === null) {
            throw new InvalidArgumentException('Support attachment transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        if ($next === SupportAttachmentState::Available && $contentDigest === null) {
            throw new InvalidArgumentException('Available support attachment requires content evidence.');
        }
        if ($next === SupportAttachmentState::Available && $row->storage_reference === null) {
            throw new InvalidArgumentException('Available support attachment requires quarantined storage.');
        }
        if ($next === SupportAttachmentState::Available) {
            $evidence = DB::table('support_attachment_validation_evidence')
                ->where('attachment_id', $row->id)->where('attachment_revision', $expectedRevision)
                ->where('scan_outcome', SupportAttachmentValidationOutcome::Clear->value)
                ->where('content_digest', $contentDigest)->latest('checked_at')->first();
            if ($evidence === null || $evidence->actual_filename !== $row->filename
                || $evidence->actual_content_type !== $row->declared_content_type
                || (int) $evidence->actual_byte_size !== (int) $row->byte_size) {
                throw new InvalidArgumentException('Available support attachment requires matching validation evidence.');
            }
        }
        $revision = $expectedRevision + 1;
        $this->history((string) $row->id, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot((string) $row->id, (string) $row->ticket_id, (string) $row->attachment_reference,
                (string) $row->filename, (string) $row->declared_content_type, (int) $row->byte_size,
                $next->value, $revision));
        DB::table('support_ticket_attachments')->where('id', $row->id)->update([
            'state' => $next->value, 'revision' => $revision,
            'content_digest' => $contentDigest ?? $row->content_digest,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $attachment): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_attachments')->where('id', $attachment->value)->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null)) {
            throw new InvalidArgumentException('Support attachment is unavailable.');
        }

        return ['record_family' => 'support', 'record_type' => 'support_attachment',
            'record_id' => (string) $row->id, 'ticket_id' => (string) $row->ticket_id,
            'attachment_reference' => (string) $row->attachment_reference, 'state' => (string) $row->state,
            'revision' => (int) $row->revision];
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
