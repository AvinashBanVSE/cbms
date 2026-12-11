<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Application\Security\CredentialSetupMode;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact prospective facts; this value object is not proof, authority or installation admission. */
final readonly class InstallationInput
{
    /** @param list<CanonicalIdentifier> $owners */
    public function __construct(
        public CanonicalIdentifier $target,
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
    ) {
        if ($ingress->kind !== 'platform' || trim($operatorAuthorization) === '' || trim($legalName) === ''
            || trim($legalForm) === '' || trim($professionalName) === ''
            || trim($professionalAssociationReference) === '' || $owners === []
            || count(array_unique(array_map(fn (CanonicalIdentifier $owner): string => $owner->value, $owners))) !== count($owners)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || CredentialSetupMode::tryFrom($credentialMode) === null) {
            throw new InvalidArgumentException('Incomplete installation input.');
        }
    }
}
