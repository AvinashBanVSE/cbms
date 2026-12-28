<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\InstallationOwnerDeliveryReference;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InstallationOwnerDeliveryReferenceTest extends TestCase
{
    public function test_reference_accepts_a_stable_non_secret_channel_key(): void
    {
        $reference = InstallationOwnerDeliveryReference::fromString('installation.temporary:setup-01');

        self::assertSame('installation.temporary:setup-01', $reference->value);
    }

    public function test_reference_rejects_empty_or_unbounded_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InstallationOwnerDeliveryReference::fromString('value with whitespace');
    }
}
