<?php

declare(strict_types=1);

namespace App\Application\Approval;

/** Server-resolved request facts. Callers cannot use this value object to supply authority claims. */
final readonly class ApprovalResolutionContext
{
    /**
     * @param  list<string>  $roleReferences
     * @param  list<string>  $beneficiaryReferences
     * @param  array<string,mixed>  $facts
     */
    private function __construct(
        public string $actorReference,
        public string $accountContext,
        public string $businessContext,
        public string $operation,
        public string $targetReference,
        public array $roleReferences = [],
        public array $beneficiaryReferences = [],
        public array $facts = [],
        public bool $protectedOwner = false,
        public string $governingEntity = '',
    ) {}

    /**
     * The owning authentication/authorization integration is the only source of this object.
     * Approval never accepts actor, role, beneficiary, owner or condition claims directly from a
     * request payload; GF-04D supplies this boundary from its verified server context.
     *
     * @param  list<string>  $roleReferences
     * @param  list<string>  $beneficiaryReferences
     * @param  array<string,mixed>  $facts
     */
    public static function fromVerifiedFacts(
        string $actorReference,
        string $accountContext,
        string $businessContext,
        string $operation,
        string $targetReference,
        array $roleReferences = [],
        array $beneficiaryReferences = [],
        array $facts = [],
        bool $protectedOwner = false,
        string $governingEntity = '',
    ): self {
        if ($actorReference === '' || $accountContext === '' || $businessContext === '' || $operation === '' || $targetReference === '') {
            throw new \InvalidArgumentException('Invalid verified approval context.');
        }

        return new self($actorReference, $accountContext, $businessContext, $operation, $targetReference,
            array_values(array_unique($roleReferences)), array_values(array_unique($beneficiaryReferences)),
            $facts, $protectedOwner, $governingEntity);
    }
}
