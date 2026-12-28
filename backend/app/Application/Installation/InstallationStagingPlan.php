<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Shared\Identity\CanonicalIdentifier;

/** Bounded protected-installation staging plan; it is not an installed identity or authority. */
final readonly class InstallationStagingPlan
{
    /** @param list<CanonicalIdentifier> $owners */
    public function __construct(
        public CanonicalIdentifier $target,
        public string $secretId,
        public int $generation,
        public string $operatorReference,
        public CanonicalIngress $ingress,
        public string $operatorAuthorization,
        public string $legalName,
        public string $legalForm,
        public string $professionalName,
        public string $professionalAssociationReference,
        public array $owners,
        public CanonicalIdentifier $accountSubject,
        public string $email,
        public string $credentialMode,
        public string $inputFingerprint,
    ) {}

    public function computedFingerprint(): string
    {
        return hash('sha256', json_encode([
            'target' => $this->target->value,
            'operator_reference' => $this->operatorReference,
            'ingress' => [$this->ingress->host, $this->ingress->kind, $this->ingress->generation],
            'operator_authorization' => $this->operatorAuthorization,
            'legal_name' => $this->legalName,
            'legal_form' => $this->legalForm,
            'professional_name' => $this->professionalName,
            'professional_association_reference' => $this->professionalAssociationReference,
            'owners' => array_map(static fn (CanonicalIdentifier $owner): string => $owner->value, $this->owners),
            'account_subject' => $this->accountSubject->value,
            'email' => $this->email,
            'credential_mode' => $this->credentialMode,
            'secret_id' => $this->secretId,
            'generation' => $this->generation,
        ], JSON_THROW_ON_ERROR));
    }
}
