<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;

/** Applies central authority before an immutable SLA policy version is configured. */
final readonly class AuthorizedSupportSlaPolicyOperations
{
    public function __construct(
        private SupportSlaPolicyVersionLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    /** @param list<string|int>|null $warningThresholds */
    public function define(
        CanonicalIdentifier $policy,
        string $policyReference,
        string $policyVersion,
        SupportSlaCycleType $cycleType,
        ?int $targetSeconds,
        ?array $warningThresholds,
        bool $customerWaitPauses,
        CarbonImmutable $effectiveFrom,
        ?CarbonImmutable $effectiveUntil,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->authority->verify('support_sla_policy_versions.define', $actor, [], [
            'record_family' => 'support', 'record_type' => 'support_sla_policy_version',
            'record_id' => $policy->value, 'policy_reference' => $policyReference,
            'policy_version' => $policyVersion, 'cycle_type' => $cycleType->value,
            'target_seconds' => $targetSeconds, 'warning_thresholds' => $warningThresholds,
            'customer_wait_pauses' => $customerWaitPauses,
            'effective_from' => $effectiveFrom->toIso8601String(),
            'effective_until' => $effectiveUntil?->toIso8601String(),
        ], $reason);

        return $this->ledger->define(
            $policy, $policyReference, $policyVersion, $cycleType, $targetSeconds, $warningThresholds,
            $customerWaitPauses, $effectiveFrom, $effectiveUntil, $actor, $reason,
        );
    }
}
