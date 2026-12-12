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
        Schema::create('clearance_delegation_ceilings', function (Blueprint $table): void {
            $table->uuid('delegation_id')->primary()->references('id')->on('authorization_delegations')->restrictOnDelete();
            $table->uuid('ceiling_id')->references('id')->on('clearance_management_ceilings')->restrictOnDelete();
            $table->jsonb('boundary');
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE clearance_delegation_ceilings ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_delegation_ceilings ADD CHECK (jsonb_typeof(boundary) = 'object');
CREATE TRIGGER clearance_delegation_ceiling_immutable BEFORE UPDATE OR DELETE ON clearance_delegation_ceilings
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance delegation authority evidence must be preserved.');
    }
};
