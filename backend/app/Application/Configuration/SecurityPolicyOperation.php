<?php

declare(strict_types=1);

namespace App\Application\Configuration;

/** Exact non-session security-policy operations under Master §§10.5–10.8. */
enum SecurityPolicyOperation: string
{
    case View = 'security_policy.view';
    case Configure = 'security_policy.configure';
    case SetOverrideEligibility = 'security_policy.set_override_eligibility';
    case RemoveOverride = 'security_policy.remove_override';
    case Synchronize = 'security_policy.synchronize';

    /** @return list<string> */
    public function targetKinds(): array
    {
        return match ($this) {
            self::SetOverrideEligibility, self::RemoveOverride => ['provider', 'organization', 'distributor', 'shop'],
            self::Synchronize => ['main'],
            default => ['main', 'provider', 'organization', 'distributor', 'shop'],
        };
    }

    /** @return list<string> */
    public function permissionKinds(): array
    {
        return $this === self::SetOverrideEligibility ? ['main', ...$this->targetKinds()] : $this->targetKinds();
    }

    public function reviewPermission(): string
    {
        if ($this === self::View) {
            throw new \InvalidArgumentException('Read operations do not admit policy changes.');
        }

        return str_replace('.', '.review_', $this->value);
    }

    public function permitsJurisdiction(string $workingKind, bool $sameScope): bool
    {
        return match ($this) {
            self::Synchronize => $workingKind === 'main' && $sameScope,
            self::SetOverrideEligibility => $workingKind === 'main' && ! $sameScope,
            default => $sameScope,
        };
    }
}
