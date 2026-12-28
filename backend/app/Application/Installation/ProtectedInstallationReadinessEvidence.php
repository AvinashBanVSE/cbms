<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Typed, non-secret readiness evidence assembled by an authorized evidence
 * source. It contains references and states only; it never carries secrets,
 * password material, MFA seeds or provider responses.
 */
final readonly class ProtectedInstallationReadinessEvidence
{
    /**
     * @param  list<CanonicalIdentifier>  $ownerIds
     */
    public function __construct(
        public CanonicalIdentifier $target,
        public int $generation,
        public string $operatorReference,
        public CanonicalIngress $ingress,
        public array $ownerIds,
        public CanonicalIdentifier $accountSubject,
        public string $email,
        public string $credentialMode,
        public InstallationReadinessEvidenceState $database,
        public InstallationReadinessEvidenceState $secretManagement,
        public InstallationReadinessEvidenceState $ownerIdentity,
        public InstallationReadinessEvidenceState $accountBinding,
        public InstallationReadinessEvidenceState $emailVerification,
        public InstallationReadinessEvidenceState $credentialEstablishment,
        public InstallationReadinessEvidenceState $mfaEnrollment,
        public InstallationReadinessEvidenceState $providerRoute,
        public InstallationReadinessEvidenceState $sender,
        public InstallationReadinessEvidenceState $configuration,
        public InstallationReadinessEvidenceState $recovery,
        public InstallationReadinessEvidenceState $audit,
        public CarbonImmutable $validUntil,
        public string $databaseReference,
        public string $secretManagerReference,
        public string $providerRouteReference,
        public string $senderReference,
        public string $configurationReference,
        public string $providerPurpose,
    ) {
        if ($generation < 1 || trim($operatorReference) === '' || strlen($operatorReference) > 150
            || $ownerIds === [] || count(array_unique(array_map(
                static fn (CanonicalIdentifier $owner): string => $owner->value,
                $ownerIds,
            ))) !== count($ownerIds)
            || trim($email) === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || trim($credentialMode) === ''
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $providerPurpose) !== 1) {
            throw new InvalidArgumentException('Protected installation readiness evidence is unavailable.');
        }

        foreach ([
            $databaseReference,
            $secretManagerReference,
            $providerRouteReference,
            $senderReference,
            $configurationReference,
        ] as $reference) {
            if (trim($reference) === '' || strlen($reference) > 255) {
                throw new InvalidArgumentException('Protected installation readiness evidence is unavailable.');
            }
        }
    }

    /** @return list<InstallationReadinessEvidenceState> */
    public function states(): array
    {
        return [
            $this->database,
            $this->secretManagement,
            $this->ownerIdentity,
            $this->accountBinding,
            $this->emailVerification,
            $this->credentialEstablishment,
            $this->mfaEnrollment,
            $this->providerRoute,
            $this->sender,
            $this->configuration,
            $this->recovery,
            $this->audit,
        ];
    }
}
