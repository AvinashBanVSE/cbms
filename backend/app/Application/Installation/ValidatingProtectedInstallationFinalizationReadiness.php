<?php

declare(strict_types=1);

namespace App\Application\Installation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Validates typed readiness evidence against the exact staged installation and
 * current database state. It is not a producer and never creates installation
 * records, consumes secrets or enables serving.
 */
final readonly class ValidatingProtectedInstallationFinalizationReadiness implements ProtectedInstallationFinalizationReadiness
{
    public function __construct(private ProtectedInstallationReadinessEvidenceProvider $evidence) {}

    public function assertReady(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): void {
        $evidence = $this->evidence->collect($plan, $reconciliation);
        $this->assertExactBinding($plan, $reconciliation, $evidence);
        $this->assertEvidenceStates($evidence);
        $this->assertCurrentDatabaseFacts($plan, $reconciliation, $evidence);
    }

    private function assertExactBinding(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        ProtectedInstallationReadinessEvidence $evidence,
    ): void {
        $owners = array_map(static fn ($owner): string => $owner->value, $plan->owners);
        $evidenceOwners = array_map(static fn ($owner): string => $owner->value, $evidence->ownerIds);
        sort($owners);
        sort($evidenceOwners);

        if ($evidence->target->value !== $plan->target->value
            || $evidence->generation !== $plan->generation
            || $evidence->operatorReference !== $plan->operatorReference
            || $evidence->ingress->host !== $plan->ingress->host
            || $evidence->ingress->kind !== $plan->ingress->kind
            || $evidence->ingress->generation !== $plan->ingress->generation
            || $evidenceOwners !== $owners
            || $evidence->accountSubject->value !== $plan->accountSubject->value
            || strtolower($evidence->email) !== strtolower($plan->email)
            || $evidence->credentialMode !== $plan->credentialMode
            || $reconciliation->target->value !== $plan->target->value
            || $reconciliation->secretId !== $plan->secretId
            || $reconciliation->generation !== $plan->generation
            || $reconciliation->inputFingerprint !== $plan->inputFingerprint) {
            throw new InvalidArgumentException('Protected installation readiness binding is unavailable.');
        }
    }

    private function assertEvidenceStates(ProtectedInstallationReadinessEvidence $evidence): void
    {
        foreach ($evidence->states() as $state) {
            if ($state !== InstallationReadinessEvidenceState::Verified) {
                throw new InvalidArgumentException('Protected installation readiness evidence is incomplete.');
            }
        }
        if ($evidence->validUntil->lte(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Protected installation readiness evidence is stale.');
        }
    }

    private function assertCurrentDatabaseFacts(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        ProtectedInstallationReadinessEvidence $evidence,
    ): void {
        /** @var object{state:string,generation:int|string}|null $control */
        $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
            ->sharedLock()->first(['state', 'generation']);
        /** @var object{target_id:string,generation:int|string,state:string,expires_at:string}|null $secret */
        $secret = DB::table('deployment_secrets')->where('id', $plan->secretId)
            ->where('target_id', $plan->target->value)->sharedLock()
            ->first(['target_id', 'generation', 'state', 'expires_at']);

        if ($control === null || $control->state !== 'preparing' || (int) $control->generation !== $plan->generation
            || $secret === null || $secret->state !== 'issued' || (int) $secret->generation !== $plan->generation
            || CarbonImmutable::now()->gte(CarbonImmutable::parse($secret->expires_at))
            || $reconciliation->reconciledAt->gte(CarbonImmutable::parse($secret->expires_at))
            || DB::table('main_portal_identity')->exists()
            || DB::table('user_masters')->where('id', $plan->accountSubject->value)->exists()
            || DB::table('user_masters')->whereRaw('lower(email) = ?', [strtolower($plan->email)])->exists()
            || DB::table('owner_masters')->whereIn('id', array_map(
                static fn ($owner): string => $owner->value,
                $plan->owners,
            ))->count() !== count($plan->owners)) {
            throw new InvalidArgumentException('Protected installation readiness database facts are unavailable.');
        }

        if ($evidence->validUntil->gt(CarbonImmutable::parse($secret->expires_at))) {
            throw new InvalidArgumentException('Protected installation readiness evidence exceeds secret validity.');
        }
    }
}
