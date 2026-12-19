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
        Schema::table('required_recovery_communication_intents', function (Blueprint $table): void {
            $table->string('message_purpose', 64)->default('security.recovery_notice');
        });

        DB::statement("ALTER TABLE required_recovery_communication_intents ADD CONSTRAINT recovery_notice_message_purpose CHECK (message_purpose = 'security.recovery_notice')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE required_recovery_communication_intents DROP CONSTRAINT IF EXISTS recovery_notice_message_purpose');
        Schema::table('required_recovery_communication_intents', function (Blueprint $table): void {
            $table->dropColumn('message_purpose');
        });
    }
};
