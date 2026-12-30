<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageOperationResult;
use App\Application\Storage\ObjectStorageReference;
use App\Application\Storage\ObjectStorageRetrievalCoordinator;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Enforces attachment lifecycle, exact ticket binding and current authority before retrieval. */
final readonly class AuthorizedSupportAttachmentDownloadOperations
{
    public function __construct(
        private SupportAttachmentLedger $attachments,
        private AuthorityChangeGuard $authority,
        private ObjectStorageRetrievalCoordinator $retrieval,
    ) {}

    public function retrieve(
        CanonicalIdentifier $attachment,
        CanonicalIdentifier $ticket,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageOperationResult {
        $before = $this->attachments->snapshot($attachment);
        if (($before['ticket_id'] ?? null) !== $ticket->value
            || ($before['state'] ?? null) !== SupportAttachmentState::Available->value) {
            throw new InvalidArgumentException('Support attachment is unavailable for download.');
        }
        $storageReference = $before['storage_reference'] ?? null;
        if (! is_string($storageReference) || $storageReference === '') {
            throw new InvalidArgumentException('Support attachment storage reference is unavailable.');
        }

        $this->authority->verify('support_attachments.download', $actor, $before, [
            ...$before,
            'record_family' => 'support',
            'record_type' => 'support_attachment',
            'ticket_id' => $ticket->value,
            'purpose' => 'support.attachment.download',
        ], $reason);

        return $this->retrieval->retrieve(new ObjectStorageAccessRequest(
            ObjectStorageReference::fromKey($storageReference),
            $actor,
            $ticket,
            'support.attachment.download',
        ));
    }
}
