<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists immutable versioned SLA targets, thresholds and customer-wait pause policy. */
final readonly class SupportSlaPolicyVersionLedger
{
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
        $this->requireReference($policyReference, 150, 'Support SLA policy reference is unavailable.');
        $this->requireReference($policyVersion, 80, 'Support SLA policy version is unavailable.');
        $this->requireReason($reason);
        if ($effectiveUntil !== null && $effectiveUntil->lessThanOrEqualTo($effectiveFrom)) {
            throw new InvalidArgumentException('Support SLA policy effective window is unavailable.');
        }
        $thresholds = $warningThresholds ?? ($targetSeconds === null ? [] : SupportSlaThresholdPolicy::defaultThresholds());
        $policyContract = new SupportSlaThresholdPolicy($cycleType, $targetSeconds, $thresholds, $customerWaitPauses);
        try {
            $thresholdJson = json_encode($policyContract->warningThresholds, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support SLA policy thresholds are unavailable.', previous: $exception);
        }

        return DB::transaction(function () use (
            $policy, $policyReference, $policyVersion, $cycleType, $targetSeconds, $thresholdJson,
            $customerWaitPauses, $effectiveFrom, $effectiveUntil, $actor, $reason,
        ): CanonicalIdentifier {
            $existing = DB::table('support_sla_policy_versions')->where('policy_reference', $policyReference)
                ->where('policy_version', $policyVersion)->where('cycle_type', $cycleType->value)
                ->lockForUpdate()->first();
            if ($existing !== null) {
                if (DatabaseRow::string($existing, 'id') !== $policy->value
                    || DatabaseRow::nullableInteger($existing, 'target_seconds') !== $targetSeconds
                    || DatabaseRow::string($existing, 'warning_thresholds') !== $thresholdJson
                    || DatabaseRow::boolean($existing, 'customer_wait_pauses') !== $customerWaitPauses
                    || ! DatabaseRow::sameTimestamp(DatabaseRow::string($existing, 'effective_from'), $effectiveFrom)
                    || ! $this->sameNullableTimestamp(DatabaseRow::nullableString($existing, 'effective_until'), $effectiveUntil)) {
                    throw new InvalidArgumentException('Support SLA policy version identity conflicts.');
                }

                return $policy;
            }
            if (DB::table('support_sla_policy_versions')->where('id', $policy->value)->exists()) {
                throw new InvalidArgumentException('Support SLA policy version identity already exists.');
            }
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'support-sla-policy:'.$policyReference.':'.$cycleType->value,
            ]);
            $this->assertNoEffectiveWindowOverlap(
                $policyReference, $cycleType, $effectiveFrom, $effectiveUntil,
            );
            DB::table('support_sla_policy_versions')->insert([
                'id' => $policy->value, 'policy_reference' => $policyReference,
                'policy_version' => $policyVersion, 'cycle_type' => $cycleType->value,
                'target_seconds' => $targetSeconds, 'warning_thresholds' => $thresholdJson,
                'customer_wait_pauses' => $customerWaitPauses, 'effective_from' => $effectiveFrom,
                'effective_until' => $effectiveUntil, 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(),
            ]);

            return $policy;
        }, 3);
    }

    private function assertNoEffectiveWindowOverlap(
        string $policyReference,
        SupportSlaCycleType $cycleType,
        CarbonImmutable $effectiveFrom,
        ?CarbonImmutable $effectiveUntil,
    ): void {
        $versions = DB::table('support_sla_policy_versions')
            ->where('policy_reference', $policyReference)
            ->where('cycle_type', $cycleType->value)
            ->lockForUpdate()
            ->get(['effective_from', 'effective_until']);

        foreach ($versions as $version) {
            if (! is_string($version->effective_from ?? null)
                || ($version->effective_until !== null && ! is_string($version->effective_until))) {
                throw new InvalidArgumentException('Support SLA policy effective window is unavailable.');
            }
            $existingFrom = CarbonImmutable::parse($version->effective_from);
            $existingUntil = $version->effective_until === null
                ? null : CarbonImmutable::parse($version->effective_until);
            $newStartsBeforeExistingEnds = $existingUntil === null
                || $effectiveFrom->lessThan($existingUntil);
            $existingStartsBeforeNewEnds = $effectiveUntil === null
                || $existingFrom->lessThan($effectiveUntil);
            if ($newStartsBeforeExistingEnds && $existingStartsBeforeNewEnds) {
                throw new InvalidArgumentException('Support SLA policy effective windows overlap.');
            }
        }
    }

    private function sameNullableTimestamp(?string $existing, ?CarbonImmutable $requested): bool
    {
        if ($existing === null || $requested === null) {
            return $existing === null && $requested === null;
        }

        return DatabaseRow::sameTimestamp($existing, $requested);
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support SLA policy operation reason is invalid.');
        }
    }
}
