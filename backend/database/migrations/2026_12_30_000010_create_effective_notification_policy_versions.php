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
        Schema::table('communication_notification_policy_versions', function (Blueprint $table): void {
            $table->unique(['id', 'policy_id', 'revision'], 'communication_notification_policy_selected_identity');
        });
        Schema::create('communication_notification_policy_effective_versions', function (Blueprint $table): void {
            $table->uuid('policy_id')->primary();
            $table->unsignedBigInteger('generation');
            $table->uuid('version_id');
            $table->unsignedBigInteger('version_revision');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('updated_at', 6);
            $table->foreign('policy_id')->references('id')->on('communication_notification_policies')->restrictOnDelete();
            $table->foreign(['version_id', 'policy_id', 'version_revision'], 'communication_effective_policy_exact_version')
                ->references(['id', 'policy_id', 'revision'])->on('communication_notification_policy_versions')->restrictOnDelete();
        });
        Schema::create('communication_notification_policy_effective_version_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_id');
            $table->unsignedBigInteger('generation');
            $table->uuid('previous_version_id')->nullable();
            $table->uuid('version_id');
            $table->unsignedBigInteger('version_revision');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('policy_id')->references('id')->on('communication_notification_policies')->restrictOnDelete();
            $table->foreign(['version_id', 'policy_id', 'version_revision'], 'communication_effective_policy_history_exact_version')
                ->references(['id', 'policy_id', 'revision'])->on('communication_notification_policy_versions')->restrictOnDelete();
            $table->unique(['policy_id', 'generation'], 'communication_effective_policy_history_generation');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_policy_effective_versions ADD CONSTRAINT communication_effective_policy_shape CHECK (
    generation > 0 AND version_revision > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_policy_effective_version_history ADD CONSTRAINT communication_effective_policy_history_shape CHECK (
    generation > 0 AND version_revision > 0 AND jsonb_typeof(snapshot) = 'object' AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_notification_policy_effective_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Effective notification policy history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_policy_effective_history_immutable BEFORE UPDATE OR DELETE
    ON communication_notification_policy_effective_version_history FOR EACH ROW EXECUTE FUNCTION cbms_notification_policy_effective_history_guard();
CREATE TRIGGER communication_notification_policy_effective_history_no_truncate BEFORE TRUNCATE
    ON communication_notification_policy_effective_version_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_policy_effective_history_guard();
CREATE FUNCTION cbms_notification_policy_effective_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE expected_generation bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Effective notification policy selection is preserved'; END IF;
    expected_generation := CASE WHEN TG_OP = 'INSERT' THEN 1 ELSE OLD.generation + 1 END;
    IF (TG_OP = 'INSERT' AND NEW.generation <> 1) OR
       (TG_OP = 'UPDATE' AND (NEW.policy_id IS DISTINCT FROM OLD.policy_id OR NEW.generation <> expected_generation)) OR
       NOT EXISTS (
           SELECT 1 FROM communication_notification_policy_effective_version_history h
           WHERE h.policy_id = NEW.policy_id AND h.generation = NEW.generation
             AND h.version_id = NEW.version_id AND h.version_revision = NEW.version_revision
             AND h.actor_reference = NEW.actor_reference AND h.reason = NEW.reason
             AND h.snapshot->>'policy_id' = NEW.policy_id::text AND h.snapshot->>'version_id' = NEW.version_id::text
             AND h.snapshot->>'version_revision' = NEW.version_revision::text AND h.snapshot->>'generation' = NEW.generation::text
       ) THEN RAISE EXCEPTION 'Invalid effective notification policy selection or missing history';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_policy_effective_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_notification_policy_effective_versions FOR EACH ROW EXECUTE FUNCTION cbms_notification_policy_effective_guard();
CREATE TRIGGER communication_notification_policy_effective_no_truncate BEFORE TRUNCATE
    ON communication_notification_policy_effective_versions FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_policy_effective_history_guard();
ALTER TABLE communication_notification_policy_effective_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_policy_effective_version_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_policy_effective_no_truncate ON communication_notification_policy_effective_versions;
DROP TRIGGER IF EXISTS communication_notification_policy_effective_guard ON communication_notification_policy_effective_versions;
DROP FUNCTION IF EXISTS cbms_notification_policy_effective_guard();
DROP TRIGGER IF EXISTS communication_notification_policy_effective_history_no_truncate ON communication_notification_policy_effective_version_history;
DROP TRIGGER IF EXISTS communication_notification_policy_effective_history_immutable ON communication_notification_policy_effective_version_history;
DROP FUNCTION IF EXISTS cbms_notification_policy_effective_history_guard();
SQL);
        Schema::dropIfExists('communication_notification_policy_effective_version_history');
        Schema::dropIfExists('communication_notification_policy_effective_versions');
        Schema::table('communication_notification_policy_versions', function (Blueprint $table): void {
            $table->dropUnique('communication_notification_policy_selected_identity');
        });
    }
};
