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
        Schema::table('normal_sessions', static function (Blueprint $table): void {
            $table->timestampTz('policy_absolute_deadline', 6)->nullable();
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE normal_sessions ADD CONSTRAINT session_policy_absolute_bound
    CHECK (policy_absolute_deadline <= absolute_deadline);
CREATE FUNCTION cbms_preserve_session_policy_deadline() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.policy_absolute_deadline IS NOT NULL AND
       (NEW.policy_absolute_deadline IS NULL OR NEW.policy_absolute_deadline > OLD.policy_absolute_deadline) THEN
        RAISE EXCEPTION 'Session policy deadline cannot be extended';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER session_policy_deadline_guard BEFORE UPDATE ON normal_sessions
    FOR EACH ROW EXECUTE FUNCTION cbms_preserve_session_policy_deadline();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Tightened session deadlines must be preserved.');
    }
};
