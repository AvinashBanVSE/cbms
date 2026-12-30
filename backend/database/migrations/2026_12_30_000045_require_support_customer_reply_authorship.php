<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE support_ticket_messages ADD CONSTRAINT support_customer_reply_requires_author
CHECK (
    (projection = 'customer_reply' AND author_participant_id IS NOT NULL AND author_participant_role IS NOT NULL)
    OR (projection <> 'customer_reply' AND author_participant_id IS NULL AND author_participant_role IS NULL)
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE support_ticket_messages DROP CONSTRAINT IF EXISTS support_customer_reply_requires_author');
    }
};
