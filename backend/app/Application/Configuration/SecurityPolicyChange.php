<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use InvalidArgumentException;

/** Exact nonsecret security-policy intent compared against current revisions. */
final readonly class SecurityPolicyChange
{
    /** @var array<string, bool|int|string|null> */
    public array $values;

    /** @var array<string, int> */
    public array $expectedRevisions;

    /**
     * @param  array<string, bool|int|string|null>  $values
     * @param  array<string, int>  $expectedRevisions
     */
    public function __construct(public SecurityPolicyOperation $operation, array $values, array $expectedRevisions)
    {
        ksort($values);
        ksort($expectedRevisions);
        if ($values === [] || $operation === SecurityPolicyOperation::View
            || ($operation === SecurityPolicyOperation::Synchronize
                ? $expectedRevisions !== []
                : array_keys($values) !== array_keys($expectedRevisions))) {
            throw new InvalidArgumentException('Invalid security policy change.');
        }
        foreach ($values as $key => $value) {
            $valid = match ($operation) {
                SecurityPolicyOperation::SetOverrideEligibility => is_bool($value),
                SecurityPolicyOperation::RemoveOverride => $value === null,
                default => is_bool($value) || is_int($value) || is_string($value),
            };
            if (! $valid || ($expectedRevisions[$key] ?? 0) < 0) {
                throw new InvalidArgumentException('Invalid security policy change.');
            }
        }
        $this->values = $values;
        $this->expectedRevisions = $expectedRevisions;
    }

    public function fingerprint(string $target): string
    {
        return hash('sha256', json_encode([$this->operation->value, $target, $this->values, $this->expectedRevisions], JSON_THROW_ON_ERROR));
    }
}
