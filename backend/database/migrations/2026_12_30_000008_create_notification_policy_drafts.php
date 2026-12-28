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
        Schema::create('communication_notification_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_definition_id');
            $table->unsignedBigInteger('event_definition_revision');
            $table->string('purpose', 100);
            $table->jsonb('applicability');
            $table->string('governance_mode', 30);
            $table->string('state', 10)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('event_definition_id')->references('id')->on('communication_event_definitions')->restrictOnDelete();
        });
        Schema::create('communication_notification_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('policy_id');
            $table->unsignedBigInteger('version');
            $table->unsignedBigInteger('revision');
            $table->string('state', 10)->default('draft');
            $table->jsonb('configuration');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('policy_id')->references('id')->on('communication_notification_policies')->restrictOnDelete();
            $table->unique(['policy_id', 'version'], 'communication_notification_policy_version_identity');
        });
        foreach ([
            ['communication_notification_policy_history', 'policy_id'],
            ['communication_notification_policy_version_history', 'version_id'],
        ] as [$tableName, $foreignColumn]) {
            Schema::create($tableName, function (Blueprint $table) use ($foreignColumn, $tableName): void {
                $table->uuid('id')->primary();
                $table->uuid($foreignColumn);
                $table->unsignedBigInteger('revision');
                $table->string('action', 20);
                $table->string('from_state', 10)->nullable();
                $table->string('to_state', 10);
                $table->string('actor_reference', 150);
                $table->string('reason', 500);
                $table->jsonb('snapshot');
                $table->timestampTz('recorded_at', 6);
                $table->unique([$foreignColumn, 'revision'], $tableName.'_revision');
            });
        }

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_policies ADD CONSTRAINT communication_notification_policy_shape CHECK (
    event_definition_revision > 0 AND length(btrim(purpose)) > 0 AND
    governance_mode IN ('independent', 'inherited_default', 'centrally_managed') AND
    state IN ('draft', 'active', 'inactive', 'archived') AND revision > 0 AND
    jsonb_typeof(applicability) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_policy_versions ADD CONSTRAINT communication_notification_policy_version_shape CHECK (
    version > 0 AND revision > 0 AND state IN ('draft', 'published', 'discarded') AND
    jsonb_typeof(configuration) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_policy_history ADD CONSTRAINT communication_notification_policy_history_shape CHECK (
    action = 'registered' AND revision > 0 AND to_state IN ('draft', 'active', 'inactive', 'archived') AND
    from_state IS NULL AND jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE communication_notification_policy_version_history ADD CONSTRAINT communication_notification_policy_version_history_shape CHECK (
    action = 'created' AND revision > 0 AND to_state = 'draft' AND from_state IS NULL AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);

CREATE FUNCTION cbms_notification_policy_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification policy history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_policy_history_immutable BEFORE UPDATE OR DELETE
    ON communication_notification_policy_history FOR EACH ROW EXECUTE FUNCTION cbms_notification_policy_history_guard();
CREATE TRIGGER communication_notification_policy_version_history_immutable BEFORE UPDATE OR DELETE
    ON communication_notification_policy_version_history FOR EACH ROW EXECUTE FUNCTION cbms_notification_policy_history_guard();
CREATE TRIGGER communication_notification_policy_history_no_truncate BEFORE TRUNCATE
    ON communication_notification_policy_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_policy_history_guard();
CREATE TRIGGER communication_notification_policy_version_history_no_truncate BEFORE TRUNCATE
    ON communication_notification_policy_version_history FOR EACH STATEMENT EXECUTE FUNCTION cbms_notification_policy_history_guard();

CREATE FUNCTION cbms_notification_policy_draft_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Notification policy Drafts are immutable until their governed lifecycle is implemented'; END IF;
    IF NEW.state <> 'draft' OR NEW.revision <> 1 THEN RAISE EXCEPTION 'Notification policy begins in Draft'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_notification_policy_draft_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_notification_policies FOR EACH ROW EXECUTE FUNCTION cbms_notification_policy_draft_guard();
CREATE TRIGGER communication_notification_policy_version_draft_guard BEFORE INSERT OR UPDATE OR DELETE
    ON communication_notification_policy_versions FOR EACH ROW EXECUTE FUNCTION cbms_notification_policy_draft_guard();

ALTER TABLE communication_notification_policies ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_policy_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_policy_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE communication_notification_policy_version_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS communication_notification_policy_version_draft_guard ON communication_notification_policy_versions;
DROP TRIGGER IF EXISTS communication_notification_policy_draft_guard ON communication_notification_policies;
DROP FUNCTION IF EXISTS cbms_notification_policy_draft_guard();
DROP TRIGGER IF EXISTS communication_notification_policy_version_history_no_truncate ON communication_notification_policy_version_history;
DROP TRIGGER IF EXISTS communication_notification_policy_history_no_truncate ON communication_notification_policy_history;
DROP TRIGGER IF EXISTS communication_notification_policy_version_history_immutable ON communication_notification_policy_version_history;
DROP TRIGGER IF EXISTS communication_notification_policy_history_immutable ON communication_notification_policy_history;
DROP FUNCTION IF EXISTS cbms_notification_policy_history_guard();
SQL);
        Schema::dropIfExists('communication_notification_policy_version_history');
        Schema::dropIfExists('communication_notification_policy_history');
        Schema::dropIfExists('communication_notification_policy_versions');
        Schema::dropIfExists('communication_notification_policies');
    }
};
