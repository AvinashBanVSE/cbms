<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportSlaCountableIntervalCalculator;
use App\Application\Support\SupportSlaCycleType;
use App\Application\Support\SupportSlaInterval;
use App\Application\Support\SupportSlaThresholdPolicy;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SupportSlaThresholdPolicyTest extends TestCase
{
    public function test_default_thresholds_warn_at_exact_target_without_declaring_breach(): void
    {
        $policy = new SupportSlaThresholdPolicy(
            SupportSlaCycleType::Resolution, 100, SupportSlaThresholdPolicy::defaultThresholds(), false,
        );

        self::assertSame(['0.5000'], $policy->reachedThresholds(50));
        self::assertSame(['0.5000', '0.7500', '0.9000', '1.0000'], $policy->reachedThresholds(100));
        self::assertFalse($policy->isBreached(100));
        self::assertTrue($policy->isBreached(101));
    }

    public function test_configurable_thresholds_are_normalized_and_reached_once(): void
    {
        $policy = new SupportSlaThresholdPolicy(
            SupportSlaCycleType::FirstMeaningfulResponse, 200, ['0.25', '0.7500'], true,
        );

        self::assertSame(['0.2500'], $policy->reachedThresholds(50));
        self::assertSame(['0.2500', '0.7500'], $policy->reachedThresholds(150));
        self::assertTrue($policy->customerWaitPauses);
    }

    public function test_countable_seconds_exclude_only_enabled_customer_wait_intervals(): void
    {
        $calculator = new SupportSlaCountableIntervalCalculator;
        $start = CarbonImmutable::parse('2027-01-04 09:00:00 Asia/Kolkata');
        $end = CarbonImmutable::parse('2027-01-04 17:00:00 Asia/Kolkata');
        $windows = [
            new SupportSlaInterval(
                CarbonImmutable::parse('2027-01-04 09:00:00 Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-04 12:00:00 Asia/Kolkata'),
            ),
            new SupportSlaInterval(
                CarbonImmutable::parse('2027-01-04 13:00:00 Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-04 17:00:00 Asia/Kolkata'),
            ),
        ];
        $pauses = [
            new SupportSlaInterval(
                CarbonImmutable::parse('2027-01-04 10:00:00 Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-04 11:00:00 Asia/Kolkata'),
            ),
            new SupportSlaInterval(
                CarbonImmutable::parse('2027-01-04 15:00:00 Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-04 16:00:00 Asia/Kolkata'),
            ),
        ];

        self::assertSame(25200, $calculator->secondsBetween($start, $end, $windows, $pauses, false));
        self::assertSame(18000, $calculator->secondsForPolicy(
            new SupportSlaThresholdPolicy(SupportSlaCycleType::Resolution, 28800, [], true),
            $start, $end, $windows, $pauses,
        ));
    }

    public function test_zero_or_duplicate_thresholds_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SupportSlaThresholdPolicy(SupportSlaCycleType::Resolution, 100, ['0', '0.5000'], false);
    }
}
