<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact target shape, not a creator grant or a commercial entitlement. */
final readonly class CreationPlan
{
    public const OPERATIONS = [
        'provider' => 'sub_portals.provision',
        'organization' => 'organizations.provision',
        'distributor' => 'distributors.provision',
        'shop' => 'shops.provision',
    ];

    public const REVIEWS = [
        'provider' => 'sub_portals.review_provision',
        'organization' => 'organizations.review_provision',
        'distributor' => 'distributors.review_provision',
        'shop' => 'shops.review_provision',
    ];

    public function __construct(
        public CanonicalIdentifier $business,
        public BusinessKind $kind,
        public ?CanonicalIdentifier $parent,
        public ?CanonicalIdentifier $reuseAccount,
    ) {
        if ($kind->isUnit() !== ($parent !== null) || (! $kind->isUnit() && $reuseAccount !== null)) {
            throw new InvalidArgumentException('Invalid creation target shape.');
        }
    }

    public function operation(): string
    {
        return self::OPERATIONS[$this->kind->value];
    }

    public function permitsCreator(string $kind, CanonicalIdentifier $context): bool
    {
        return match ($kind) {
            'main' => true,
            'provider' => $this->kind === BusinessKind::Organization,
            'organization' => $this->kind->isUnit() && $this->parent?->value === $context->value,
            default => false,
        };
    }
}
