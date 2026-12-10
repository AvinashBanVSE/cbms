<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE execution_attempts DROP CONSTRAINT execution_attempt_state');
        DB::statement("ALTER TABLE execution_attempts ADD CONSTRAINT execution_attempt_state CHECK (status IN ('pending', 'committed', 'uncertain', 'aborted'))");
        DB::statement('ALTER TABLE capacity_pools ADD CONSTRAINT capacity_pool_bounds CHECK (version > 0 AND (limit_value IS NULL OR limit_value >= 0))');
        DB::statement('ALTER TABLE capacity_allocations ADD CONSTRAINT capacity_valid_period CHECK (expires_at > created_at)');
        DB::statement('ALTER TABLE capacity_allocations DROP CONSTRAINT capacity_subject_identity');
        DB::statement("CREATE UNIQUE INDEX capacity_active_subject ON capacity_allocations (pool_key, subject_key) WHERE state IN ('reserved', 'consumed', 'uncertain')");
        Schema::table('durable_outbox', function (Blueprint $table): void {
            $table->uuid('claim_token')->nullable();
            $table->timestampTz('claimed_until', 6)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('delivery_state', 20)->default('pending');
            $table->char('receipt_hash', 64)->nullable();
        });
        DB::statement('ALTER TABLE durable_outbox ADD CONSTRAINT outbox_claim_pair CHECK ((claim_token IS NULL) = (claimed_until IS NULL))');
        DB::statement("ALTER TABLE durable_outbox ADD CONSTRAINT outbox_delivery_state CHECK (delivery_state IN ('pending', 'claimed', 'uncertain', 'delivered'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE durable_outbox DROP CONSTRAINT outbox_delivery_state');
        DB::statement('ALTER TABLE durable_outbox DROP CONSTRAINT outbox_claim_pair');
        Schema::table('durable_outbox', function (Blueprint $table): void {
            $table->dropColumn(['claim_token', 'claimed_until', 'attempts', 'delivery_state', 'receipt_hash']);
        });
        DB::statement('DROP INDEX capacity_active_subject');
        DB::statement('ALTER TABLE capacity_allocations ADD CONSTRAINT capacity_subject_identity UNIQUE (pool_key, subject_key)');
        DB::statement('ALTER TABLE capacity_allocations DROP CONSTRAINT capacity_valid_period');
        DB::statement('ALTER TABLE capacity_pools DROP CONSTRAINT capacity_pool_bounds');
        DB::statement('ALTER TABLE execution_attempts DROP CONSTRAINT execution_attempt_state');
        DB::statement("ALTER TABLE execution_attempts ADD CONSTRAINT execution_attempt_state CHECK (status IN ('pending', 'committed', 'uncertain'))");
    }
};
