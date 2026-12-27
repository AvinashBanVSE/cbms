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
}
