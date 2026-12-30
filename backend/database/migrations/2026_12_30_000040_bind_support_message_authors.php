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
        Schema::table('support_ticket_messages', function (Blueprint $table): void {
            $table->uuid('author_participant_id')->nullable();
            $table->string('author_participant_role', 100)->nullable();
            $table->foreign('author_participant_id')->references('id')->on('support_ticket_participants')
                ->restrictOnDelete();
            $table->index(['author_participant_id', 'author_participant_role'], 'support_message_author_participant');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_ticket_messages ADD CONSTRAINT support_ticket_message_author_binding CHECK (
    (
        (author_participant_id IS NULL AND author_participant_role IS NULL) OR
        (author_participant_id IS NOT NULL AND author_participant_role IN ('customer','provider_agent'))
    ) AND
    (projection = 'customer_reply' OR (author_participant_id IS NULL AND author_participant_role IS NULL))
);
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE support_ticket_messages DROP CONSTRAINT IF EXISTS support_ticket_message_author_binding');
        Schema::table('support_ticket_messages', function (Blueprint $table): void {
            $table->dropForeign(['author_participant_id']);
            $table->dropIndex('support_message_author_participant');
            $table->dropColumn(['author_participant_id', 'author_participant_role']);
        });
    }
};
