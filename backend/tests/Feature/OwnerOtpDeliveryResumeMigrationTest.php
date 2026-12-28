<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Tests\TestCase;

final class OwnerOtpDeliveryResumeMigrationTest extends TestCase
{
    public function test_owner_otp_delivery_resume_migration_loads_as_a_laravel_migration(): void
    {
        $migration = require database_path('migrations/2026_12_29_000003_add_owner_otp_delivery_resume_state.php');

        self::assertInstanceOf(Migration::class, $migration);
    }

    public function test_owner_delivery_claim_migration_loads_as_a_laravel_migration(): void
    {
        $migration = require database_path('migrations/2026_12_30_000004_add_owner_delivery_claim_state.php');

        self::assertInstanceOf(Migration::class, $migration);
    }

    public function test_owner_delivery_outcome_migration_loads_as_a_laravel_migration(): void
    {
        $migration = require database_path('migrations/2026_12_30_000005_add_owner_delivery_outcome_state.php');

        self::assertInstanceOf(Migration::class, $migration);
    }
}
