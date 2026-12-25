<?php

declare(strict_types=1);

namespace App\Application\Communication;

use SensitiveParameter;

/** Ephemeral credential material returned by a protected resolver; never serialize or log it. */
final readonly class ProviderEmailCredential
{
    private function __construct(
        public string $reference,
        public int $generation,
        public string $kind,
        private ?string $username,
        #[SensitiveParameter] private string $secret,
    ) {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $reference) !== 1
            || $generation < 1 || ! in_array($kind, ['smtp', 'zoho_cpaas_api_key', 'mailjet_api'], true)
            || $secret === '' || (in_array($kind, ['smtp', 'mailjet_api'], true) && trim((string) $username) === '')) {
            throw new \InvalidArgumentException('Provider Email credential is unavailable.');
        }
    }

    public static function smtp(string $reference, int $generation, string $username, #[SensitiveParameter] string $password): self
    {
        return new self($reference, $generation, 'smtp', $username, $password);
    }

    public static function zohoCpaas(string $reference, int $generation, #[SensitiveParameter] string $apiKey): self
    {
        return new self($reference, $generation, 'zoho_cpaas_api_key', null, self::normalizeZohoKey($apiKey));
    }

    public static function mailjet(string $reference, int $generation, #[SensitiveParameter] string $apiKey,
        #[SensitiveParameter] string $secretKey): self
    {
        return new self($reference, $generation, 'mailjet_api', self::normalizeToken($apiKey), self::normalizeToken($secretKey));
    }

    public function username(): ?string
    {
        return $this->username;
    }

    public function secret(): string
    {
        return $this->secret;
    }

    /** @return array{reference:string,generation:int,kind:string,material:string} */
    public function __debugInfo(): array
    {
        return ['reference' => $this->reference, 'generation' => $this->generation, 'kind' => $this->kind, 'material' => '[redacted]'];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('Provider credentials cannot be serialized.');
    }

    private static function normalizeZohoKey(string $apiKey): string
    {
        $apiKey = trim($apiKey);
        $apiKey = preg_replace('/^Zoho-enczapikey\s+/i', '', $apiKey) ?? '';
        if ($apiKey === '' || preg_match('/[\r\n]/', $apiKey) === 1) {
            throw new \InvalidArgumentException('Provider Email credential is unavailable.');
        }

        return $apiKey;
    }

    private static function normalizeToken(string $value): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/[\r\n]/', $value) === 1) {
            throw new \InvalidArgumentException('Provider Email credential is unavailable.');
        }

        return $value;
    }
}
