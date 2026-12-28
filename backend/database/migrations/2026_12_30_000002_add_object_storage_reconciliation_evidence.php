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
        Schema::table('object_storage_versions', function (Blueprint $table): void {
            $table->uuid('operation_id')->nullable();
            $table->unique('operation_id', 'object_storage_operation_identity');
        });

        Schema::create('object_storage_operation_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('version_id');
            $table->uuid('operation_id');
            $table->string('operation_state', 20);
            $table->string('version_reference', 150)->nullable();
            $table->string('evidence_reference', 150)->nullable();
            $table->uuid('actor_id');
            $table->uuid('context_id');
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('version_id')->references('id')->on('object_storage_versions')->restrictOnDelete();
            $table->index(['version_id', 'created_at'], 'object_storage_reconciliation_history');
        });

        DB::statement(<<<'SQL'
ALTER TABLE object_storage_operation_reconciliations ADD CONSTRAINT object_storage_reconciliation_shape CHECK (
    operation_state IN ('committed', 'uncertain', 'not_found', 'rejected', 'unavailable') AND
    (version_reference IS NULL OR version_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') AND
    (evidence_reference IS NULL OR evidence_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') AND
    reason <> '' AND reason = btrim(reason)
)
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('object_storage_operation_reconciliations');
        Schema::table('object_storage_versions', function (Blueprint $table): void {
            $table->dropUnique('object_storage_operation_identity');
            $table->dropColumn('operation_id');
        });
    }
};
