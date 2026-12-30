<?php

declare(strict_types=1);

namespace App\Application\Configuration\ReferenceData;

use InvalidArgumentException;

/**
 * A single imported shared-reference record.
 *
 * This is deliberately not an identity, address-proof, eligibility or legal
 * record.  It carries only source data needed by a consuming module.
 *
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.2
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.3(D)-(E)
 */
final readonly class ReferenceDataImportRecord
{
    public function __construct(
        public string $dataset,
        public string $code,
        public string $label,
        public ?string $parentCode = null,
    ) {
        self::identifier($dataset, 'Reference-data dataset');
        self::code($code);
        self::label($label);
        if ($parentCode !== null) {
            self::code($parentCode);
            if ($parentCode === $code) {
                throw new InvalidArgumentException('Reference-data record cannot parent itself.');
            }
        }
    }

    /** @return array{dataset:string,code:string,label:string,parent_code:?string} */
    public function toArray(): array
    {
        return [
            'dataset' => $this->dataset,
            'code' => $this->code,
            'label' => $this->label,
            'parent_code' => $this->parentCode,
        ];
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    private static function code(string $value): void
    {
        // Codes remain strings so leading zeroes and significant punctuation
        // survive import without numeric coercion.
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 100
            || preg_match('/[\r\n\x00]/', $value) === 1) {
            throw new InvalidArgumentException('Reference-data code is unavailable.');
        }
    }

    private static function label(string $value): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 200
            || preg_match('/[\r\n\x00]/', $value) === 1) {
            throw new InvalidArgumentException('Reference-data label is unavailable.');
        }
    }
}
