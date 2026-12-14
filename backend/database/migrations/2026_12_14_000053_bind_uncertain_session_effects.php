<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve old unresolved attempts without inventing missing target evidence.
        DB::statement('ALTER TABLE execution_attempts ADD COLUMN effect_keys jsonb');
        DB::statement("ALTER TABLE execution_attempts ADD CONSTRAINT execution_effect_keys_shape CHECK (effect_keys IS NULL OR (jsonb_typeof(effect_keys) = 'array' AND jsonb_array_length(effect_keys) > 0))");
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_execution_effect_keys_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.effect_keys IS DISTINCT FROM OLD.effect_keys THEN
        RAISE EXCEPTION 'Execution effect evidence is immutable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER execution_effect_keys_immutable BEFORE UPDATE ON execution_attempts
FOR EACH ROW EXECUTE FUNCTION cbms_execution_effect_keys_guard();
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Execution effect evidence must be preserved.');
    }
};
