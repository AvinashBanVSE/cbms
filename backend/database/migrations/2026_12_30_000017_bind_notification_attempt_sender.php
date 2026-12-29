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
        Schema::table('communication_notification_delivery_attempts', function (Blueprint $table): void {
            $table->string('sender_identity_reference', 150)->nullable()->after('credential_generation');
        });
        DB::statement('ALTER TABLE communication_notification_delivery_attempts ADD CONSTRAINT communication_notification_attempt_sender_shape CHECK ((route_reference IS NULL AND sender_identity_reference IS NULL) OR (route_reference IS NOT NULL AND length(btrim(sender_identity_reference)) > 0))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE communication_notification_delivery_attempts DROP CONSTRAINT IF EXISTS communication_notification_attempt_sender_shape');
        Schema::table('communication_notification_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn('sender_identity_reference');
        });
    }
};
