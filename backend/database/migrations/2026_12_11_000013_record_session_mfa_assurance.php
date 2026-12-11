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
        Schema::table('normal_sessions', function (Blueprint $table): void {
            $table->boolean('mfa_proved')->default(false);
        });
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_session_mfa_assurance_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.mfa_proved IS DISTINCT FROM OLD.mfa_proved THEN
        RAISE EXCEPTION 'Session authentication assurance cannot be rewritten';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER session_mfa_assurance_guard BEFORE UPDATE OF mfa_proved ON normal_sessions
    FOR EACH ROW EXECUTE FUNCTION cbms_session_mfa_assurance_guard();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Session authentication evidence must not be discarded.');
    }
};
