<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE credential_identities ADD COLUMN user_activation_generation bigint NOT NULL DEFAULT 1
    CHECK (user_activation_generation > 0);

CREATE FUNCTION cbms_account_state_activation_fence() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    UPDATE credential_identities SET user_activation_generation = user_activation_generation + 1 WHERE user_id = NEW.id;
    RETURN NULL;
END $$;

CREATE TRIGGER account_state_activation_fence AFTER UPDATE OF state ON user_masters
    FOR EACH ROW WHEN (OLD.state IS DISTINCT FROM NEW.state AND NEW.state IN ('Suspended', 'Deactivated', 'Terminated'))
    EXECUTE FUNCTION cbms_account_state_activation_fence();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('An obsolete User-bound activation must not become valid again.');
    }
};
