<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use InvalidArgumentException;

/** Immutable result returned only after the owning domain checks current eligibility and cause-specific review. */
final readonly class ClearanceRestorationEvidence
{
    public function __construct(
        public CanonicalIdentifier $grant,
        public int $grantVersion,
        public string $governingType,
        public CanonicalIdentifier $governingId,
        public CanonicalIdentifier $actor,
        public ClearanceRestorationCause $cause,
        public CanonicalIdentifier $sourceReference,
        public ?CanonicalIdentifier $reviewReference,
        public int $sourceVersion,
        public DateTimeImmutable $evaluatedAt,
    ) {
        if ($grantVersion < 1 || $sourceVersion < 1 || $governingType === ''
            || ($cause->requiresDurableReview() && $reviewReference === null)) {
            throw new InvalidArgumentException('Cause-specific Clearance restoration evidence is incomplete.');
        }
    }

    /** @return array<string, string|int|null> */
    public function snapshot(): array
    {
        return [
            'grant_id' => $this->grant->value,
            'grant_version' => $this->grantVersion,
            'governing_type' => $this->governingType,
            'governing_id' => $this->governingId->value,
            'actor_id' => $this->actor->value,
            'cause' => $this->cause->value,
            'source_reference' => $this->sourceReference->value,
            'review_reference' => $this->reviewReference?->value,
            'source_version' => $this->sourceVersion,
            'evaluated_at' => $this->evaluatedAt->format(DATE_ATOM),
        ];
    }
}
