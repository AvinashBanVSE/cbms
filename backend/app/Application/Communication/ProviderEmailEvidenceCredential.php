<?php

declare(strict_types=1);

namespace App\Application\Communication;

use SensitiveParameter;

/** Ephemeral, separately-scoped OAuth access token for provider Email Logs. */
final readonly class ProviderEmailEvidenceCredential
{
    public function __construct(
        public string $reference,
        public int $generation,
        #[SensitiveParameter] private string $accessToken,
    ) {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $reference) !== 1
            || $generation < 1 || trim($accessToken) === '' || preg_match('/[\r\n]/', $accessToken) === 1) {
            throw new \InvalidArgumentException('Provider Email evidence credential is unavailable.');
        }
    }

    public function accessToken(): string
    {
        return $this->accessToken;
    }

    /** @return array{reference:string,generation:int,material:string} */
    public function __debugInfo(): array
    {
        return ['reference' => $this->reference, 'generation' => $this->generation, 'material' => '[redacted]'];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('Provider Email evidence credentials cannot be serialized.');
    }
}
