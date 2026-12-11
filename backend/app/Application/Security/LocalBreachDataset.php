<?php

declare(strict_types=1);

namespace App\Application\Security;

use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * A trusted import signer attests each complete range, including a genuinely empty range.
 * Deployment supplies the pinned key, dataset location and maximum age. No default dataset is trusted.
 */
final readonly class LocalBreachDataset implements BreachChecker
{
    public function __construct(
        private string $directory,
        private string $verificationKey,
        private int $maximumAgeSeconds,
    ) {}

    public function isBreached(#[SensitiveParameter] string $password): bool
    {
        $digest = strtoupper(sha1($password));
        $prefix = substr($digest, 0, 5);
        $stem = rtrim($this->directory, '/').'/'.$prefix;
        try {
            if ($this->directory === '' || $this->maximumAgeSeconds < 1 || strlen($this->verificationKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                throw new RuntimeException('Invalid local trust configuration.');
            }
            $manifest = $this->read($stem.'.manifest', 256);
            $signature = $this->read($stem.'.sig', SODIUM_CRYPTO_SIGN_BYTES);
            $body = $this->read($stem.'.txt', 2097152);
            if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
                || ! sodium_crypto_sign_verify_detached($signature, $manifest, $this->verificationKey)
                || ! preg_match('/\ACBMS-BREACH-RANGE-V1\n([A-F0-9]{5})\n([a-f0-9]{64})\n([0-9]{1,11})\n([0-9]{1,11})\n\z/D', $manifest, $parts)) {
                throw new RuntimeException('Invalid local attestation.');
            }
            $now = now()->getTimestamp();
            $issued = (int) $parts[3];
            $expires = (int) $parts[4];
            if ($parts[1] !== $prefix || ! hash_equals($parts[2], hash('sha256', $body))
                || $issued > $now || $now - $issued > $this->maximumAgeSeconds || $now >= $expires) {
                throw new RuntimeException('Local range unqualified.');
            }

            return BreachRange::contains($body, substr($digest, 5));
        } catch (Throwable) {
            throw new RuntimeException('Local breach range unavailable.');
        }
    }

    /** @param int<1, 2097152> $limit */
    private function read(string $path, int $limit): string
    {
        $bytes = is_file($path) ? @file_get_contents($path, length: $limit + 1) : false;
        if ($bytes === false || strlen($bytes) > $limit) {
            throw new RuntimeException('Invalid local range file.');
        }

        return $bytes;
    }
}
