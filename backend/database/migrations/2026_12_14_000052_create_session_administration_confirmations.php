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
        Schema::create('session_administration_confirmations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('confirmation_id')->unique();
            $table->uuid('actor_id');
            $table->uuid('actor_session_id');
            $table->uuid('account_id');
            $table->string('operation', 150);
            $table->jsonb('frozen_payload');
            $table->char('payload_hash', 64);
            $table->char('session_binding_hash', 64);
            $table->timestampTz('prepared_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('confirmed_at', 6)->nullable();
            $table->uuid('consumed_by_attempt')->nullable()->unique();
            $table->uuid('proof_id')->nullable()->unique();
            $table->foreign('actor_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('actor_session_id')->references('id')->on('normal_sessions')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->foreign('consumed_by_attempt')->references('id')->on('execution_attempts')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE session_administration_confirmations ADD COLUMN attempt_owner varchar(100) GENERATED ALWAYS AS ('security') STORED, ADD COLUMN attempt_context varchar(100) GENERATED ALWAYS AS (account_id::text) STORED");
        DB::statement('ALTER TABLE session_administration_confirmations ADD CONSTRAINT session_admin_confirmation_exact_attempt FOREIGN KEY (consumed_by_attempt, attempt_owner, attempt_context) REFERENCES execution_attempts (id, owner, context_key) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE session_administration_confirmations ADD CONSTRAINT session_admin_confirmation_shape CHECK (operation IN ('sessions.revoke_other','sessions.bulk_revoke') AND payload_hash ~ '^[a-f0-9]{64}$' AND session_binding_hash ~ '^[a-f0-9]{64}$' AND expires_at > prepared_at AND expires_at <= prepared_at + interval '5 minutes' AND (confirmed_at IS NULL OR (confirmed_at >= prepared_at AND confirmed_at < expires_at)) AND ((consumed_by_attempt IS NULL AND proof_id IS NULL) OR (consumed_by_attempt IS NOT NULL AND proof_id IS NOT NULL AND confirmed_at IS NOT NULL)))");
        DB::statement('ALTER TABLE session_administration_confirmations ENABLE ROW LEVEL SECURITY');
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_session_administration_confirmation_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR TG_OP = 'TRUNCATE' THEN
        RAISE EXCEPTION 'Session administration confirmation is preserved';
    END IF;
    IF TG_OP = 'UPDATE' AND (
        NEW.id IS DISTINCT FROM OLD.id OR NEW.confirmation_id IS DISTINCT FROM OLD.confirmation_id OR
        NEW.actor_id IS DISTINCT FROM OLD.actor_id OR NEW.actor_session_id IS DISTINCT FROM OLD.actor_session_id OR
        NEW.account_id IS DISTINCT FROM OLD.account_id OR NEW.operation IS DISTINCT FROM OLD.operation OR
        NEW.frozen_payload IS DISTINCT FROM OLD.frozen_payload OR NEW.payload_hash IS DISTINCT FROM OLD.payload_hash OR
        NEW.session_binding_hash IS DISTINCT FROM OLD.session_binding_hash OR NEW.prepared_at IS DISTINCT FROM OLD.prepared_at OR
        NEW.expires_at IS DISTINCT FROM OLD.expires_at OR OLD.consumed_by_attempt IS NOT NULL OR
        (OLD.confirmed_at IS NOT NULL AND NEW.confirmed_at IS DISTINCT FROM OLD.confirmed_at)
    ) THEN
        RAISE EXCEPTION 'Session administration confirmation is immutable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER session_administration_confirmation_update BEFORE UPDATE ON session_administration_confirmations
    FOR EACH ROW EXECUTE FUNCTION cbms_session_administration_confirmation_guard();
CREATE TRIGGER session_administration_confirmation_delete BEFORE DELETE ON session_administration_confirmations
    FOR EACH ROW EXECUTE FUNCTION cbms_session_administration_confirmation_guard();
CREATE TRIGGER session_administration_confirmation_truncate BEFORE TRUNCATE ON session_administration_confirmations
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_session_administration_confirmation_guard();
CREATE FUNCTION cbms_session_administration_confirmation_require_audit() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.consumed_by_attempt IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM execution_attempts attempt
        JOIN mandatory_audit audit ON audit.attempt_id = attempt.id
        WHERE attempt.id = NEW.consumed_by_attempt AND attempt.owner = 'security'
          AND attempt.context_key = NEW.account_id::text AND attempt.operation = NEW.operation
          AND attempt.status = 'committed' AND audit.owner = 'security'
          AND audit.event = NEW.operation AND audit.facts->>'proof' = NEW.proof_id::text
    ) THEN
        RAISE EXCEPTION 'Session administration confirmation requires committed proof and audit';
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER session_administration_confirmation_require_audit
    AFTER UPDATE ON session_administration_confirmations
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION cbms_session_administration_confirmation_require_audit();
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('session_administration_confirmations');
        DB::statement('DROP FUNCTION IF EXISTS cbms_session_administration_confirmation_guard(), cbms_session_administration_confirmation_require_audit()');
    }
};
