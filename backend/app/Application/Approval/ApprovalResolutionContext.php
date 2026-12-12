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
    public function __construct(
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
}
