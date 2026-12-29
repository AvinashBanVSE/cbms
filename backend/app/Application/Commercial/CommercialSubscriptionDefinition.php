<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

/**
 * Immutable accepted subscription identity and term snapshot.
 *
 * This contract carries accepted references; it does not select a plan,
 * create a trial, verify payment or grant an entitlement by itself.
 */
final readonly class CommercialSubscriptionDefinition
{
    /** @param array<string,mixed> $acceptedTerms */
    public function __construct(
        public CommercialSubscriptionFamily $family,
        public string $subjectReference,
        public string $commercialAccountReference,
        public string $productReference,
        public int $productVersion,
        public array $acceptedTerms,
        public DateTimeImmutable $effectiveFrom,
        public ?DateTimeImmutable $effectiveUntil = null,
    ) {
        self::reference($subjectReference, 'Commercial subscription subject');
        self::reference($commercialAccountReference, 'Commercial account');
        self::reference($productReference, 'Commercial subscription product');
        if ($productVersion < 1) {
            throw new InvalidArgumentException('Commercial subscription product version is unavailable.');
        }
        if (array_is_list($acceptedTerms) || $acceptedTerms === []) {
            throw new InvalidArgumentException('Commercial subscription terms are unavailable.');
        }
        self::assertSafeTerms($acceptedTerms);
        if ($effectiveUntil !== null && $effectiveUntil <= $effectiveFrom) {
            throw new InvalidArgumentException('Commercial subscription term interval is unavailable.');
        }
    }

    public function canonicalTerms(): string
    {
        $terms = $this->acceptedTerms;
        self::sortKeys($terms);

        try {
            return json_encode($terms, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial subscription terms are unavailable.', previous: $exception);
        }
    }

    public function termsFingerprint(): string
    {
        return hash('sha256', $this->canonicalTerms());
    }

    /** @param array<string,mixed> $terms */
    private static function assertSafeTerms(array $terms): void
    {
        foreach ($terms as $key => $value) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $key) !== 1
                || preg_match('/(?:password|secret|token|otp|private[_-]?key|credential)/i', $key) === 1) {
                throw new InvalidArgumentException('Commercial subscription terms are unavailable.');
            }
            if (is_array($value)) {
                if (array_is_list($value)) {
                    foreach ($value as $item) {
                        if (is_array($item)) {
                            self::assertSafeTerms($item);
                        }
                    }
                } else {
                    self::assertSafeTerms($value);
                }
            }
        }
    }

    /** @param array<string,mixed> &$value */
    private static function sortKeys(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item) && ! array_is_list($item)) {
                self::sortKeys($item);
            }
        }
        unset($item);
        ksort($value);
    }

    private static function reference(string $value, string $label): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
