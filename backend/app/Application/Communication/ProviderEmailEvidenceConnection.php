<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Illuminate\Support\Str;

/** Exact non-secret snapshot for a provider evidence inquiry. */
final readonly class ProviderEmailEvidenceConnection
{
    public function __construct(
        public string $adapterIdentity,
        public int $adapterVersion,
        public string $connectionId,
        public int $configurationVersion,
        public string $credentialReference,
        public int $credentialGeneration,
        public ZohoCpaasDataCenter $dataCenter,
        public int $timeoutSeconds = 10,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $adapterIdentity) !== 1
            || $adapterVersion < 1 || ! Str::isUuid($connectionId) || $configurationVersion < 1
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $credentialReference) !== 1
            || $credentialGeneration < 1 || $timeoutSeconds < 1 || $timeoutSeconds > 30) {
            throw new \InvalidArgumentException('Provider Email evidence connection is unavailable.');
        }
    }
}
