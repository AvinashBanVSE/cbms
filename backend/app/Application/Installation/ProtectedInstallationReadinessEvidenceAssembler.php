<?php

declare(strict_types=1);

namespace App\Application\Installation;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Composes independently acquired, typed readiness components for one exact
 * staged installation. It records no secrets and grants no installation right.
 */
final readonly class ProtectedInstallationReadinessEvidenceAssembler
{
    public function assemble(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        ProtectedInstallationReadinessEvidenceComponent $database,
        ProtectedInstallationReadinessEvidenceComponent $secretManagement,
        ProtectedInstallationReadinessEvidenceComponent $ownerIdentity,
        ProtectedInstallationReadinessEvidenceComponent $accountBinding,
        ProtectedInstallationReadinessEvidenceComponent $emailVerification,
        ProtectedInstallationReadinessEvidenceComponent $credentialEstablishment,
        ProtectedInstallationReadinessEvidenceComponent $mfaEnrollment,
        ProtectedInstallationReadinessEvidenceComponent $providerRoute,
        ProtectedInstallationReadinessEvidenceComponent $sender,
        ProtectedInstallationReadinessEvidenceComponent $configuration,
        ProtectedInstallationReadinessEvidenceComponent $recovery,
        ProtectedInstallationReadinessEvidenceComponent $audit,
        CarbonImmutable $validUntil,
        string $providerPurpose,
    ): ProtectedInstallationReadinessEvidence {
        if ($plan->target->value !== $reconciliation->target->value
            || $plan->secretId !== $reconciliation->secretId
            || $plan->generation !== $reconciliation->generation
            || $plan->inputFingerprint !== $reconciliation->inputFingerprint
            || ! hash_equals($plan->computedFingerprint(), $plan->inputFingerprint)
            || $providerPurpose === '' || $providerPurpose !== trim($providerPurpose)) {
            throw new InvalidArgumentException('Protected installation readiness evidence binding is unavailable.');
        }

        return new ProtectedInstallationReadinessEvidence(
            $plan->target,
            $plan->generation,
            $plan->operatorReference,
            $plan->ingress,
            $plan->owners,
            $plan->accountSubject,
            $plan->email,
            $plan->credentialMode,
            $database->state,
            $secretManagement->state,
            $ownerIdentity->state,
            $accountBinding->state,
            $emailVerification->state,
            $credentialEstablishment->state,
            $mfaEnrollment->state,
            $providerRoute->state,
            $sender->state,
            $configuration->state,
            $recovery->state,
            $audit->state,
            $validUntil,
            $database->reference,
            $secretManagement->reference,
            $providerRoute->reference,
            $sender->reference,
            $configuration->reference,
            $providerPurpose,
        );
    }
}
