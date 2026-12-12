<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use DateTimeImmutable;
use InvalidArgumentException;

/** Immutable positive grant snapshot; this initial resolver requires every boundary explicitly. */
final readonly class SensitiveClearanceGrant
{
    public function __construct(
        public string $id,
        public string $subjectKind,
        public string $subject,
        public string $business,
        public string $resource,
        public string $operation,
        public string $field,
        public string $target,
        public string $state,
        public DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
    ) {
        if ($id === '' || ! in_array($subjectKind, ['user', 'role'], true) || $subject === ''
            || ! in_array($state, ['Active', 'Suspended', 'Expired', 'Revoked', 'Terminated'], true)
            || min(strlen($business), strlen($resource), strlen($operation), strlen($field), strlen($target)) === 0
            || ($endsAt !== null && $endsAt <= $startsAt)) {
            throw new InvalidArgumentException('Invalid Sensitive Clearance grant.');
        }
    }

    /** @param list<string> $roles */
    public function matches(ClearanceContext $context, DateTimeImmutable $at, string $user, array $roles): bool
    {
        if (! $context->eligible || $this->state !== 'Active' || $at < $this->startsAt
            || ($this->endsAt !== null && $at >= $this->endsAt)) {
            return false;
        }
        if (($this->subjectKind === 'user' && $this->subject !== $user)
            || ($this->subjectKind === 'role' && ! in_array($this->subject, $roles, true))) {
            return false;
        }

        foreach (['business', 'resource', 'operation', 'field', 'target'] as $dimension) {
            if ($this->{$dimension} !== $context->{$dimension}) {
                return false;
            }
        }

        return true;
    }
}
