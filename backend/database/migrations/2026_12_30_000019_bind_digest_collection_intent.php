<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communication_notification_digest_collections', function (Blueprint $table): void {
            $table->uuid('source_intent_id')->nullable()->after('occurrence_id');
            $table->foreign('source_intent_id')->references('id')
                ->on('communication_notification_intents')->restrictOnDelete();
            $table->index('source_intent_id');
        });
    }

    public function down(): void
    {
        Schema::table('communication_notification_digest_collections', function (Blueprint $table): void {
            $table->dropForeign(['source_intent_id']);
            $table->dropIndex(['source_intent_id']);
            $table->dropColumn('source_intent_id');
        });
    }
};
