<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE execution_attempts ADD COLUMN request_binding char(64)');
        DB::statement("ALTER TABLE execution_attempts ADD CONSTRAINT execution_request_binding_shape CHECK (request_binding IS NULL OR request_binding ~ '^[a-f0-9]{64}$')");
    }

    public function down(): void
    {
        throw new RuntimeException('Committed request bindings cannot be discarded.');
    }
};
