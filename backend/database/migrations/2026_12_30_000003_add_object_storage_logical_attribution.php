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
        Schema::table('object_storage_objects', function (Blueprint $table): void {
            $table->string('logical_scope', 100)->nullable();
            $table->string('logical_reference', 150)->nullable();
            $table->index(['logical_scope', 'logical_reference'], 'object_storage_logical_identity');
        });

        DB::statement(<<<'SQL'
ALTER TABLE object_storage_objects ADD CONSTRAINT object_storage_logical_shape CHECK (
    (logical_scope IS NULL AND logical_reference IS NULL) OR
    (logical_scope ~ '^[a-z][a-z0-9_.-]{1,99}$' AND
     logical_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$')
)
SQL);
    }

    public function down(): void
    {
        Schema::table('object_storage_objects', function (Blueprint $table): void {
            $table->dropIndex('object_storage_logical_identity');
            $table->dropColumn(['logical_scope', 'logical_reference']);
        });
    }
};
