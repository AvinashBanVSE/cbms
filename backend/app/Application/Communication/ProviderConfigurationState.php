<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Shared state contract for the five independent CPR.R001 configuration definitions. */
enum ProviderConfigurationState: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';

    public function isInitial(): bool
    {
        return $this === self::Draft;
    }

    public function isTerminal(): bool
    {
        return $this === self::Archived;
    }

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Active, self::Archived],
            self::Active => [self::Inactive, self::Archived],
            self::Inactive => [self::Active, self::Archived],
            self::Archived => [],
        }, true);
    }

    public function allowsDraftEdit(): bool
    {
        return $this === self::Draft;
    }

    /** Qualification, immutable effective-version changes and protected rotation require independent authority. */
    public function allowsConfigurationOperation(): bool
    {
        return $this !== self::Archived;
    }

    /** State eligibility only; every current route, purpose and security prerequisite remains independent. */
    public function allowsNewDispatch(): bool
    {
        return $this === self::Active;
    }

    /** Authenticated exact existing-attempt evidence remains eligible in every referenced configuration state. */
    public function allowsExistingAttemptReconciliation(): bool
    {
        return true;
    }
}
