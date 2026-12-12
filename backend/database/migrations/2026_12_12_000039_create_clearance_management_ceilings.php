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
        Schema::create('clearance_management_ceilings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('account_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->uuid('context_id');
            $table->uuid('governing_id');
            $table->string('operation_key', 100);
            $table->uuid('authority_source_id');
            $table->jsonb('boundary');
            $table->uuid('actor_id');
            $table->text('reason');
            $table->timestampTz('created_at', 6);
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE clearance_management_ceilings ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_management_ceilings ADD CONSTRAINT clearance_ceiling_shape CHECK (
    operation_key IN ('clearances.grant','clearances.modify','clearances.expand','clearances.suspend',
        'clearances.restore','clearances.revoke','clearances.review') AND
    jsonb_typeof(boundary) = 'object' AND length(btrim(reason)) > 0
);
CREATE TRIGGER clearance_ceiling_immutable BEFORE UPDATE OR DELETE ON clearance_management_ceilings
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance ceiling authority evidence must be preserved.');
    }
};
