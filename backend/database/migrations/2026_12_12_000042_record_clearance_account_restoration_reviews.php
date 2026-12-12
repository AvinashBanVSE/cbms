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
        Schema::create('clearance_account_restoration_reviews', function (Blueprint $table): void {
            $table->uuid('grant_id')->references('id')->on('sensitive_clearance_grants')->restrictOnDelete();
            $table->uuid('account_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->uuid('restriction_id')->references('operation_id')->on('user_account_history')->restrictOnDelete();
            $table->uuid('restoration_id')->references('operation_id')->on('user_account_history')->restrictOnDelete();
            $table->unsignedBigInteger('grant_version');
            $table->uuid('reviewer_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->text('reason');
            $table->timestampTz('reviewed_at', 6);
            $table->primary(['grant_id', 'account_id', 'grant_version', 'restriction_id'], 'clearance_account_review_exact');
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE clearance_account_restoration_reviews ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_account_restoration_reviews ADD CHECK (grant_version > 0 AND length(btrim(reason)) > 0);
CREATE TRIGGER clearance_account_review_immutable BEFORE UPDATE OR DELETE ON clearance_account_restoration_reviews
    FOR EACH ROW EXECUTE FUNCTION cbms_clearance_history_guard();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Clearance restoration evidence must be preserved.');
    }
};
