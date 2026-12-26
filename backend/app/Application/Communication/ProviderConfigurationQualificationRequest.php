<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact provider configuration version and intended channel/purpose; contains no credential material. */
final readonly class ProviderConfigurationQualificationRequest
{
    public function __construct(
        public CanonicalIdentifier $configuration,
        public int $version,
        public ProviderConfigurationKind $kind,
        public ProviderChannel $channel,
        public string $externalEnvironment,
        public string $purpose,
        public string $adapterIdentity,
        public int $adapterVersion,
        public ?ProviderEmailConnection $emailConnection = null,
    ) {
        if ($version < 1 || $adapterVersion < 1
            || $kind === ProviderConfigurationKind::ProviderDefinition
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $externalEnvironment) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1) {
            throw new InvalidArgumentException('Invalid provider configuration qualification request.');
        }
    }
}
