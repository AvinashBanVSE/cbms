<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

/**
 * Immutable accepted terms for one purchased add-on.
 *
 * The definition binds either an eligible base subscription or an explicitly
 * accepted independent service reference. It does not grant an entitlement,
 * select a provider, reserve capacity or perform billing.
 */
final readonly class CommercialPurchasedAddonDefinition
{
    /** @param array<array-key,mixed> $acceptedTerms */
    public function __construct(
        public CommercialAddonType $type,
        public string $subjectReference,
        public string $commercialAccountReference,
        public string $addonReference,
        public int $addonVersion,
        public ?CanonicalIdentifier $baseSubscription,
        public ?string $independentServiceReference,
        public array $acceptedTerms,
        public DateTimeImmutable $effectiveFrom,
        public ?DateTimeImmutable $effectiveUntil = null,
    ) {
        self::reference($subjectReference, 'Purchased add-on subject');
        self::reference($commercialAccountReference, 'Purchased add-on commercial account');
        self::reference($addonReference, 'Purchased add-on reference');
        if ($addonVersion < 1) {
            throw new InvalidArgumentException('Purchased add-on version is unavailable.');
        }
        if (($baseSubscription === null) === ($independentServiceReference === null)) {
            throw new InvalidArgumentException('Purchased add-on eligibility binding is unavailable.');
        }
        if ($independentServiceReference !== null) {
            self::reference($independentServiceReference, 'Purchased add-on independent service');
        }
        if (count($acceptedTerms) === 0) {
            throw new InvalidArgumentException('Purchased add-on terms are unavailable.');
        }
        self::assertSafeTerms($acceptedTerms);
        if ($effectiveUntil !== null && $effectiveUntil <= $effectiveFrom) {
            throw new InvalidArgumentException('Purchased add-on term interval is unavailable.');
        }
    }

    public function canonicalTerms(): string
    {
        $terms = $this->acceptedTerms;
        self::sortKeys($terms);

        try {
            return json_encode($terms, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Purchased add-on terms are unavailable.', previous: $exception);
        }
    }

    public function termsFingerprint(): string
    {
        return hash('sha256', $this->canonicalTerms());
    }

    /** @param array<array-key,mixed> $terms */
    private static function assertSafeTerms(array $terms): void
    {
        foreach ($terms as $key => $value) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $key) !== 1
                || preg_match('/(?:password|secret|token|otp|private[_-]?key|credential)/i', $key) === 1) {
                throw new InvalidArgumentException('Purchased add-on terms are unavailable.');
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

    /** @param array<array-key,mixed> &$value */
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
