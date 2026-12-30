<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;
use JsonException;

/** Immutable, version-bound SLA target and warning thresholds under SUP.R020–SUP.R024. */
final readonly class SupportSlaThresholdPolicy
{
    /** @var list<string> */
    public array $warningThresholds;

    /** @param list<string|int> $warningThresholds */
    public function __construct(
        public SupportSlaCycleType $cycleType,
        public ?int $targetSeconds,
        array $warningThresholds,
        public bool $customerWaitPauses,
    ) {
        if ($targetSeconds !== null && $targetSeconds < 1) {
            throw new InvalidArgumentException('Support SLA target is unavailable.');
        }
        if ($targetSeconds === null && $warningThresholds !== []) {
            throw new InvalidArgumentException('Support SLA warnings require a target.');
        }
        $normalized = [];
        foreach ($warningThresholds as $threshold) {
            if (! is_int($threshold) && ! is_string($threshold)) {
                throw new InvalidArgumentException('Support SLA threshold is unavailable.');
            }
            $value = self::normalizeThreshold((string) $threshold);
            if (in_array($value, $normalized, true)) {
                throw new InvalidArgumentException('Support SLA thresholds must be unique.');
            }
            $normalized[] = $value;
        }
        sort($normalized, SORT_STRING);
        $this->warningThresholds = $normalized;
    }

    /** @return list<string> */
    public static function defaultThresholds(): array
    {
        return ['0.5000', '0.7500', '0.9000', '1.0000'];
    }

    /** @return list<string> */
    public function reachedThresholds(int $countableElapsedSeconds): array
    {
        if ($countableElapsedSeconds < 0 || $this->targetSeconds === null) {
            throw new InvalidArgumentException('Support SLA elapsed interval is unavailable.');
        }
        $reached = [];
        foreach ($this->warningThresholds as $threshold) {
            [$numerator, $denominator] = self::fraction($threshold);
            if ($countableElapsedSeconds * $denominator >= $this->targetSeconds * $numerator) {
                $reached[] = $threshold;
            }
        }

        return $reached;
    }

    public function isBreached(int $countableElapsedSeconds): bool
    {
        if ($countableElapsedSeconds < 0) {
            throw new InvalidArgumentException('Support SLA elapsed interval is unavailable.');
        }

        return $this->targetSeconds !== null && $countableElapsedSeconds > $this->targetSeconds;
    }

    /** @return array{0:int,1:int} */
    public static function fraction(string $threshold): array
    {
        $normalized = self::normalizeThreshold($threshold);
        [$whole, $digits] = explode('.', $normalized, 2);

        return [((int) $whole * 10000) + (int) $digits, 10000];
    }

    public static function normalizeThreshold(string $threshold): string
    {
        if (preg_match('/^(0|1)(?:\.([0-9]{1,4}))?$/D', $threshold) !== 1) {
            throw new InvalidArgumentException('Support SLA threshold is unavailable.');
        }
        [$whole, $fraction] = array_pad(explode('.', $threshold, 2), 2, '');
        $fraction = str_pad($fraction, 4, '0');
        if ($whole === '0' && (int) $fraction === 0) {
            throw new InvalidArgumentException('Support SLA threshold must be positive.');
        }

        return $whole.'.'.$fraction;
    }

    public static function fromStoredRow(object $row): self
    {
        if (! is_string($row->cycle_type ?? null) || ! is_string($row->warning_thresholds ?? null)
            || ! is_bool($row->customer_wait_pauses ?? null)
            || ! is_numeric($row->target_seconds ?? null) && $row->target_seconds !== null) {
            throw new InvalidArgumentException('Support SLA policy version is unavailable.');
        }
        try {
            $thresholds = json_decode($row->warning_thresholds, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support SLA policy thresholds are unavailable.', previous: $exception);
        }
        if (! is_array($thresholds) || ! array_is_list($thresholds)) {
            throw new InvalidArgumentException('Support SLA policy thresholds are unavailable.');
        }
        $cycle = SupportSlaCycleType::tryFrom($row->cycle_type);
        if ($cycle === null) {
            throw new InvalidArgumentException('Support SLA policy cycle is unavailable.');
        }

        return new self(
            $cycle,
            $row->target_seconds === null ? null : (int) $row->target_seconds,
            array_map(static fn (mixed $value): string|int => is_int($value) || is_string($value)
                ? $value : throw new InvalidArgumentException('Support SLA policy thresholds are unavailable.'), $thresholds),
            $row->customer_wait_pauses,
        );
    }
}
