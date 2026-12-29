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
            $table->string('credential_reference', 150)->nullable()->after('connection_version');
        });

        // Existing attempt history may predate this binding and cannot be repaired by inference.
        // NOT VALID preserves those rows while enforcing the binding for every new or changed row.
        DB::statement("ALTER TABLE communication_notification_delivery_attempts ADD CONSTRAINT communication_notification_attempt_credential_shape CHECK ((route_reference IS NULL AND credential_reference IS NULL) OR (route_reference IS NOT NULL AND length(btrim(credential_reference)) > 0)) NOT VALID");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE communication_notification_delivery_attempts DROP CONSTRAINT IF EXISTS communication_notification_attempt_credential_shape');
        Schema::table('communication_notification_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn('credential_reference');
        });
    }
};
