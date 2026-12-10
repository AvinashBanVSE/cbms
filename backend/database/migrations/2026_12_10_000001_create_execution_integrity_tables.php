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
        Schema::create('execution_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('owner', 100);
            $table->string('operation', 150);
            $table->string('context_key', 100);
            $table->string('request_key', 150);
            $table->char('fingerprint', 64);
            $table->string('outcome_key', 150)->nullable();
            $table->string('status', 20);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('completed_at', 6)->nullable();
            $table->unique(['owner', 'operation', 'context_key', 'request_key'], 'execution_attempt_identity');
        });
        DB::statement("ALTER TABLE execution_attempts ADD CONSTRAINT execution_attempt_state CHECK (status IN ('pending', 'committed', 'uncertain'))");
        DB::statement("ALTER TABLE execution_attempts ADD CONSTRAINT execution_attempt_completion CHECK ((status = 'committed') = (completed_at IS NOT NULL))");

        Schema::create('mandatory_audit', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attempt_id');
            $table->string('owner', 100);
            $table->string('event', 150);
            $table->string('actor_key', 100);
            $table->string('context_key', 100);
            $table->jsonb('facts');
            $table->timestampTz('occurred_at', 6);
            $table->foreign('attempt_id')->references('id')->on('execution_attempts')->restrictOnDelete();
        });
        DB::statement("CREATE FUNCTION cbms_reject_audit_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Audit records are append only'; END \$\$");
        DB::statement('CREATE TRIGGER mandatory_audit_immutable BEFORE UPDATE OR DELETE ON mandatory_audit FOR EACH ROW EXECUTE FUNCTION cbms_reject_audit_mutation()');
        Schema::create('durable_outbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('attempt_id');
            $table->string('owner', 100);
            $table->string('event', 150);
            $table->jsonb('payload');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('delivered_at', 6)->nullable();
            $table->foreign('attempt_id')->references('id')->on('execution_attempts')->restrictOnDelete();
        });

        Schema::create('capacity_pools', function (Blueprint $table): void {
            $table->string('pool_key', 150)->primary();
            $table->unsignedBigInteger('limit_value')->nullable();
            $table->unsignedBigInteger('version');
        });
        Schema::create('capacity_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('pool_key', 150);
            $table->string('subject_key', 150);
            $table->uuid('attempt_id');
            $table->string('state', 20);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('created_at', 6);
            $table->foreign('pool_key')->references('pool_key')->on('capacity_pools')->restrictOnDelete();
            $table->foreign('attempt_id')->references('id')->on('execution_attempts')->restrictOnDelete();
            $table->unique(['pool_key', 'subject_key'], 'capacity_subject_identity');
        });
        DB::statement("ALTER TABLE capacity_allocations ADD CONSTRAINT capacity_allocation_state CHECK (state IN ('reserved', 'consumed', 'released', 'uncertain'))");
        DB::statement("CREATE INDEX capacity_active_pool ON capacity_allocations (pool_key) WHERE state IN ('reserved', 'consumed', 'uncertain')");
    }

    public function down(): void
    {
        Schema::dropIfExists('capacity_allocations');
        Schema::dropIfExists('capacity_pools');
        Schema::dropIfExists('durable_outbox');
        Schema::dropIfExists('mandatory_audit');
        DB::statement('DROP FUNCTION IF EXISTS cbms_reject_audit_mutation()');
        Schema::dropIfExists('execution_attempts');
    }
};
