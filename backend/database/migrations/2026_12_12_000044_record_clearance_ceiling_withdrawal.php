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
        Schema::create('clearance_ceiling_withdrawals', function (Blueprint $table): void {
            $table->uuid('ceiling_id')->primary()->references('id')->on('clearance_management_ceilings')->restrictOnDelete();
            $table->uuid('actor_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->text('reason');
            $table->jsonb('authority');
            $table->timestampTz('recorded_at', 6);
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE clearance_ceiling_withdrawals ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_ceiling_withdrawals ADD CHECK (length(btrim(reason)) > 0 AND jsonb_typeof(authority) = 'object');
CREATE TRIGGER clearance_ceiling_withdrawal_immutable BEFORE UPDATE OR DELETE ON clearance_ceiling_withdrawals
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance ceiling withdrawal evidence must be preserved.');
    }
};
