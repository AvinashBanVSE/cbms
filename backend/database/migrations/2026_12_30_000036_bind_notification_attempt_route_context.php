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
            $table->string('route_context_kind', 20)->nullable()->after('route_version');
            $table->uuid('route_context_id')->nullable()->after('route_context_kind');
        });

        // Historical attempts may predate durable context binding and cannot be repaired by inference.
        // NOT VALID preserves them while enforcing exact context pairing on new or changed rows.
        DB::statement("ALTER TABLE communication_notification_delivery_attempts ADD CONSTRAINT communication_notification_attempt_route_context_shape CHECK ((route_reference IS NULL AND route_context_kind IS NULL AND route_context_id IS NULL) OR (route_reference IS NOT NULL AND route_context_kind IN ('main', 'provider', 'customer') AND route_context_id IS NOT NULL)) NOT VALID");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE communication_notification_delivery_attempts DROP CONSTRAINT IF EXISTS communication_notification_attempt_route_context_shape');
        Schema::table('communication_notification_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn(['route_context_kind', 'route_context_id']);
        });
    }
};
