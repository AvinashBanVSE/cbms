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
        Schema::create('communication_channel_qualification_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('catalogue_id');
            $table->uuid('contract_version_id');
            $table->unsignedBigInteger('contract_revision');
            $table->unsignedBigInteger('selection_generation');
            $table->string('channel', 32);
            $table->string('external_environment', 100);
            $table->string('adapter_identity', 150);
            $table->unsignedInteger('adapter_version');
            $table->string('purpose', 100);
            $table->string('method', 100);
            $table->string('actual_result', 20);
            $table->timestampTz('checked_at', 6);
            $table->timestampTz('recheck_at', 6);
            $table->string('evidence_reference', 200);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('recorded_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('communication_channel_catalogues')->restrictOnDelete();
            $table->foreign(['contract_version_id', 'catalogue_id', 'contract_revision'], 'communication_qualification_current_contract')
                ->references(['id', 'catalogue_id', 'revision'])->on('communication_channel_contract_versions')->restrictOnDelete();
            $table->foreign(['contract_version_id', 'contract_revision'], 'communication_qualification_contract_revision')
                ->references(['contract_version_id', 'revision'])->on('communication_channel_contract_history')->restrictOnDelete();
            $table->index([
                'catalogue_id', 'contract_version_id', 'contract_revision', 'selection_generation', 'checked_at',
            ], 'communication_qualification_current_lookup');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE communication_channel_qualification_evidence ADD CONSTRAINT communication_qualification_shape CHECK (
    channel IN ('email', 'sms', 'whatsapp', 'mobile_push', 'desktop_push') AND
    external_environment ~ '^[a-z][a-z0-9_.-]{0,99}$' AND
    adapter_identity ~ '^[a-z][a-z0-9_.-]{1,149}$' AND adapter_version > 0 AND
    purpose ~ '^[a-z][a-z0-9_.-]{0,99}$' AND
    method ~ '^[a-z][a-z0-9_.-]{1,99}$' AND
    actual_result IN ('qualified', 'not_qualified', 'indeterminate') AND
    contract_revision > 0 AND selection_generation > 0 AND checked_at <= recorded_at AND recheck_at > checked_at AND
    evidence_reference ~ '^[a-zA-Z0-9][a-zA-Z0-9_.:@/-]{0,199}$' AND
    actor_reference <> '' AND btrim(actor_reference) = actor_reference AND
    reason <> '' AND btrim(reason) = reason
);
ALTER TABLE communication_channel_qualification_evidence ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_communication_qualification_evidence_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Communication qualification evidence is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_qualification_evidence_immutable
    BEFORE UPDATE OR DELETE ON communication_channel_qualification_evidence
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_qualification_evidence_guard();
CREATE TRIGGER communication_qualification_evidence_no_truncate
    BEFORE TRUNCATE ON communication_channel_qualification_evidence
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_qualification_evidence_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM communication_channel_qualification_evidence) THEN
        RAISE EXCEPTION 'Communication qualification evidence prevents rollback';
    END IF;
END $$;
DROP TRIGGER IF EXISTS communication_qualification_evidence_no_truncate ON communication_channel_qualification_evidence;
DROP TRIGGER IF EXISTS communication_qualification_evidence_immutable ON communication_channel_qualification_evidence;
DROP FUNCTION IF EXISTS cbms_communication_qualification_evidence_guard();
SQL);
        Schema::dropIfExists('communication_channel_qualification_evidence');
    }
};
