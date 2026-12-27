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
        if ($ingress->kind !== 'platform' || ! self::bounded($operatorAuthorization, 150)
            || ! self::bounded($legalName, 255) || ! self::bounded($legalForm, 100)
            || ! self::bounded($professionalName, 255)
            || ! self::bounded($professionalAssociationReference, 150) || $owners === []
            || count(array_unique(array_map(fn (CanonicalIdentifier $owner): string => $owner->value, $owners))) !== count($owners)
            || strlen($email) > 254 || $email !== trim($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || CredentialSetupMode::tryFrom($credentialMode) === null) {
            throw new InvalidArgumentException('Incomplete installation input.');
        }
    }

    private static function bounded(string $value, int $maximum): bool
    {
        return trim($value) !== '' && strlen($value) <= $maximum;
    }
}
