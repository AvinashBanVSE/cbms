<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Classification is independent of Permission Category and retention; no clearance is issued here. */
final class DataProtection
{
    public static function effective(string $minimum, ?string $authorizedOverride): string
    {
        if (! in_array($minimum, ['normal', 'sensitive'], true)
            || ($authorizedOverride !== null && ! in_array($authorizedOverride, ['normal', 'sensitive'], true))) {
            throw new InvalidArgumentException('Unknown data classification.');
        }

        return $minimum === 'sensitive' || $authorizedOverride === 'sensitive' ? 'sensitive' : 'normal';
    }

    /** All independent authorization and clearance checks must be established by the owning evaluator. */
    public static function canDisclose(RecordPurpose $purpose, bool $authorized, bool $cleared): bool
    {
        return ! $purpose->nonDisclosable && $authorized
            && ($purpose->classification === 'normal' || $cleared);
    }

    /** All authority facts must be resolved from current trusted sources by the owning operation. */
    public static function canDiscloseElement(
        DataElement $element,
        string $effectiveClassification,
        bool $authorized,
        bool $cleared,
    ): bool {
        if (! in_array($effectiveClassification, ['normal', 'sensitive'], true)) {
            return false;
        }

        return ! $element->nonDisclosable && $authorized
            && ($effectiveClassification === 'normal' || $cleared);
    }
}
