<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE execution_attempts ADD COLUMN retry_count integer NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE execution_attempts ADD CONSTRAINT execution_retry_count CHECK (retry_count >= 0)');
    }

    public function down(): void
    {
        throw new RuntimeException('Original-request retry evidence cannot be discarded.');
    }
};
