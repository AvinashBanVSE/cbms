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
        Schema::create('object_storage_objects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('scope', 100);
            $table->string('stable_reference', 150);
            $table->string('kind', 20);
            $table->string('context_kind', 20);
            $table->uuid('context_id');
            $table->unsignedBigInteger('current_version')->default(0);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['scope', 'stable_reference'], 'object_storage_object_identity');
            $table->index(['context_kind', 'context_id'], 'object_storage_object_context');
        });

        Schema::create('object_storage_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('object_id');
            $table->unsignedBigInteger('version');
            $table->string('file_name', 255)->nullable();
            $table->unsignedBigInteger('content_length');
            $table->char('sha256', 64);
            $table->string('format_version', 50);
            $table->boolean('encrypted');
            $table->string('encryption_key_reference', 150)->nullable();
            $table->string('operation_state', 20);
            $table->string('scan_state', 20);
            $table->string('version_reference', 150)->nullable();
            $table->string('evidence_reference', 150)->nullable();
            $table->timestampTz('created_at', 6);
            $table->foreign('object_id')->references('id')->on('object_storage_objects')->restrictOnDelete();
            $table->unique(['object_id', 'version'], 'object_storage_version_identity');
            $table->index(['object_id', 'operation_state', 'scan_state'], 'object_storage_version_state');
        });

        DB::statement(<<<'SQL'
ALTER TABLE object_storage_objects ADD CONSTRAINT object_storage_object_shape CHECK (
    scope ~ '^[a-z][a-z0-9_.-]{1,99}$' AND
    stable_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$' AND
    kind IN ('original', 'replica', 'temporary', 'archive', 'migrated') AND
    context_kind IN ('main', 'provider', 'organization', 'unit') AND
    current_version >= 0
)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE object_storage_versions ADD CONSTRAINT object_storage_version_shape CHECK (
    version > 0 AND content_length >= 0 AND sha256 ~ '^[a-f0-9]{64}$' AND
    format_version ~ '^[a-z][a-z0-9_.-]{0,49}$' AND
    operation_state IN ('committed', 'uncertain', 'not_found', 'rejected', 'unavailable') AND
    scan_state IN ('passed', 'rejected', 'quarantined', 'unavailable') AND
    (encrypted = FALSE OR encryption_key_reference IS NOT NULL) AND
    (version_reference IS NULL OR version_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$') AND
    (evidence_reference IS NULL OR evidence_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
)
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('object_storage_versions');
        Schema::dropIfExists('object_storage_objects');
    }
};
