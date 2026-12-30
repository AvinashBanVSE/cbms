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
        Schema::table('commercial_ledger_journals', function (Blueprint $table): void {
            $table->string('journal_kind', 20)->default('original');
            $table->uuid('linked_journal_id')->nullable();
            $table->foreign('linked_journal_id')->references('id')->on('commercial_ledger_journals')->restrictOnDelete();
            $table->index(['context_reference', 'linked_journal_id'], 'commercial_ledger_linked_journal_lookup');
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_ledger_journals ADD CONSTRAINT commercial_ledger_correction_shape CHECK (
    journal_kind IN ('original','reversal','adjustment') AND
    ((journal_kind = 'original' AND linked_journal_id IS NULL) OR
     (journal_kind IN ('reversal','adjustment') AND linked_journal_id IS NOT NULL))
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE commercial_ledger_journals DROP CONSTRAINT IF EXISTS commercial_ledger_correction_shape');
        Schema::table('commercial_ledger_journals', function (Blueprint $table): void {
            $table->dropForeign(['linked_journal_id']);
            $table->dropIndex('commercial_ledger_linked_journal_lookup');
            $table->dropColumn(['journal_kind', 'linked_journal_id']);
        });
    }
};
