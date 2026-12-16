<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Authorization\TemplateSelection;
use App\Application\Execution\TrustedContext;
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
        public ?TemplateSelection $profile = null,
        public bool $localManagement = false,
        public ?string $accountBinding = null,
        public ?CanonicalIdentifier $selectedProvider = null,
    ) {
        if (($selectedProvider !== null && $kind !== BusinessKind::Organization)
            || ($accountBinding !== null && ($reuseAccount !== null || preg_match('/^[a-f0-9]{64}$/D', $accountBinding) !== 1))
            || $kind->isUnit() !== ($parent !== null) || (! $kind->isUnit() && ($reuseAccount !== null || $localManagement))) {
            throw new InvalidArgumentException('Invalid creation target shape.');
        }
    }

    public function binding(TrustedContext $actor): string
    {
        return hash('sha256', json_encode([$actor->actor->value, $actor->account->value,
            $actor->kind, $actor->purpose, $actor->context->value,
            $this->business->value, $this->kind->value, $this->parent?->value, $this->reuseAccount?->value, $this->profile?->id->value, $this->profile?->version,
            ...($this->selectedProvider === null ? [] : ['selected_provider' => $this->selectedProvider->value]),
            ...($this->accountBinding === null ? [] : [$this->accountBinding]),
            ...($this->kind->isUnit() ? [$this->localManagement] : [])], JSON_THROW_ON_ERROR));
    }

    public function operation(): string
    {
        return self::OPERATIONS[$this->kind->value];
    }

    public function permitsCreator(string $kind, CanonicalIdentifier $context): bool
    {
        return match ($kind) {
            'main' => ! $this->localManagement,
            'provider' => $this->kind === BusinessKind::Organization && $this->selectedProvider === null,
            'organization' => $this->kind->isUnit() && $this->parent?->value === $context->value,
            default => false,
        };
    }
}
