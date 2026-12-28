<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\InstallationOwnerDeliveryState;
use PHPUnit\Framework\TestCase;

final class InstallationOwnerDeliveryStateTest extends TestCase
{
    public function test_delivery_outcomes_are_explicit_and_uncertain_is_not_success(): void
    {
        self::assertSame('pending', InstallationOwnerDeliveryState::Pending->value);
        self::assertSame('claimed', InstallationOwnerDeliveryState::Claimed->value);
        self::assertSame('delivered', InstallationOwnerDeliveryState::Delivered->value);
        self::assertSame('uncertain', InstallationOwnerDeliveryState::Uncertain->value);
        self::assertNotSame(
            InstallationOwnerDeliveryState::Uncertain,
            InstallationOwnerDeliveryState::Delivered,
        );
    }
}
