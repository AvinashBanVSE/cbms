<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use InvalidArgumentException;

/** Exact nonsecret intent compared against current revisions and bound to proof and approval. */
final readonly class SessionPolicyChange
{
    /** @var array<string, int|bool|null> */
    public array $values;

    /** @var array<string, int> */
    public array $expectedRevisions;

    /**
     * @param  array<string, int|bool|null>  $values
     * @param  array<string, int>  $expectedRevisions
     */
    public function __construct(public SessionPolicyOperation $operation, array $values, array $expectedRevisions)
    {
        ksort($values);
        ksort($expectedRevisions);
        if ($values === [] || $operation === SessionPolicyOperation::View
            || ($operation === SessionPolicyOperation::Synchronize ? $expectedRevisions !== [] : array_keys($values) !== array_keys($expectedRevisions))) {
            throw new InvalidArgumentException('Invalid session policy change.');
        }
        foreach ($values as $key => $value) {
            $valid = match ($operation) {
                SessionPolicyOperation::SetOverrideEligibility => is_bool($value),
                SessionPolicyOperation::RemoveOverride => $value === null,
                default => is_int($value) && $value > 0,
            };
            if (! $valid || ($expectedRevisions[$key] ?? 0) < 0) {
                throw new InvalidArgumentException('Invalid session policy change.');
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
