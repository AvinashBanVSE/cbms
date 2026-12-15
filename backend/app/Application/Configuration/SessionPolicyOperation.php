<?php

declare(strict_types=1);

namespace App\Application\Configuration;

/** Exact session-policy operations under Master §10.8 and Group 04 SES.R010/R018. */
enum SessionPolicyOperation: string
{
    case View = 'session_policy.view';
    case Configure = 'session_policy.configure';
    case SetLockedMaximum = 'session_policy.set_locked_maximum';
    case SetOverrideEligibility = 'session_policy.set_override_eligibility';
    case RemoveOverride = 'session_policy.remove_override';
    case Synchronize = 'session_policy.synchronize';

    /** @return list<string> Portal and business kinds in which the operation has a target. */
    public function targetKinds(): array
    {
        $subordinates = ['provider', 'organization', 'distributor', 'shop'];

        return match ($this) {
            self::SetLockedMaximum, self::Synchronize => ['main'],
            self::SetOverrideEligibility, self::RemoveOverride => $subordinates,
            default => ['main', ...$subordinates],
        };
    }

    /** @return list<string> Permission applicability includes the Main Portal governor. */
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
            self::SetLockedMaximum, self::Synchronize => $workingKind === 'main' && $sameScope,
            self::SetOverrideEligibility => $workingKind === 'main' && ! $sameScope,
            default => $sameScope,
        };
    }
}
