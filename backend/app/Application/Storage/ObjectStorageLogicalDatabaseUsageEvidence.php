<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Exact logical-database measurement evidence. It deliberately contains no
 * physical database-size field and cannot be produced by the default runtime.
 */
final readonly class ObjectStorageLogicalDatabaseUsageEvidence
{
    public function __construct(
        public CanonicalIdentifier $context,
        public CanonicalIdentifier $measurement,
        public string $policyReference,
        public int $policyVersion,
        public int $logicalBytes,
        public string $sourceReference,
        public CanonicalIdentifier $evidenceReference,
        public CarbonImmutable $measuredAt,
    ) {
        self::identifier($policyReference, 'Object storage measurement policy');
        self::identifier($sourceReference, 'Object storage measurement source');
        if ($policyVersion < 1 || $logicalBytes < 0) {
            throw new InvalidArgumentException('Object storage logical database usage evidence is unavailable.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'context' => $this->context->value,
            'measurement' => $this->measurement->value,
            'policy_reference' => $this->policyReference,
            'policy_version' => $this->policyVersion,
            'logical_bytes' => $this->logicalBytes,
            'source_reference' => $this->sourceReference,
            'evidence_reference' => $this->evidenceReference->value,
            'measured_at' => $this->measuredAt->toIso8601String(),
        ];
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.:-]{0,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
