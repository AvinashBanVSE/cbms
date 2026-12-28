<?php

declare(strict_types=1);

namespace App\Application\Installation;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Validates typed readiness evidence against the exact staged installation and
 * current database state. It is not a producer and never creates installation
 * records, consumes secrets or enables serving.
 */
final readonly class ValidatingProtectedInstallationFinalizationReadiness implements ProtectedInstallationFinalizationReadiness
{
    private readonly ProtectedInstallationDatabaseReadiness $database;

    public function __construct(
        private ProtectedInstallationReadinessEvidenceProvider $evidence,
        ?ProtectedInstallationDatabaseReadiness $database = null,
    ) {
        $this->database = $database ?? new ProtectedInstallationDatabaseReadiness();
    }

    public function assertReady(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): void {
        $evidence = $this->evidence->collect($plan, $reconciliation);
        $this->assertExactBinding($plan, $reconciliation, $evidence);
        $this->assertEvidenceStates($evidence);
        $expiresAt = $this->database->assertReady($plan, $reconciliation);
        if ($evidence->validUntil->gt($expiresAt)) {
            throw new InvalidArgumentException('Protected installation readiness evidence exceeds secret validity.');
        }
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

}
