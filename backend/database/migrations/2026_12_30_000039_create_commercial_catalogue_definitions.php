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
        Schema::create('commercial_catalogues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('record_type', 40);
            $table->string('stable_reference', 100);
            $table->string('state', 20)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['record_type', 'stable_reference'], 'commercial_catalogue_identity');
            $table->index(['record_type', 'state']);
        });
        Schema::create('commercial_catalogue_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('catalogue_id');
            $table->unsignedBigInteger('version');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('state', 20)->default('draft');
            $table->jsonb('definition');
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('commercial_catalogues')->restrictOnDelete();
            $table->unique(['catalogue_id', 'version'], 'commercial_catalogue_version_identity');
            $table->index(['catalogue_id', 'state']);
        });
        Schema::create('commercial_catalogue_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('catalogue_id');
            $table->uuid('version_id')->nullable();
            $table->unsignedBigInteger('revision');
            $table->string('action', 40);
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20)->nullable();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('catalogue_id')->references('id')->on('commercial_catalogues')->restrictOnDelete();
            $table->foreign('version_id')->references('id')->on('commercial_catalogue_versions')->restrictOnDelete();
            $table->unique(['catalogue_id', 'version_id', 'revision', 'action'], 'commercial_catalogue_history_identity');
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_catalogues ADD CONSTRAINT commercial_catalogue_shape CHECK (
    record_type IN ('base_plan_family','product','price_book','commercial_policy','module','entitlement','addon_type','capacity') AND
    state IN ('draft','active','inactive','archived') AND revision > 0 AND
    length(btrim(stable_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_catalogue_versions ADD CONSTRAINT commercial_catalogue_version_shape CHECK (
    version > 0 AND revision > 0 AND state IN ('draft','published','discarded') AND
    jsonb_typeof(definition) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE commercial_catalogue_history ADD CONSTRAINT commercial_catalogue_history_shape CHECK (
    revision > 0 AND action IN ('registered','version_created','version_edited','version_published','version_discarded',
        'catalogue_active','catalogue_inactive','catalogue_archived') AND
    (from_state IS NULL OR from_state IN ('draft','active','inactive','archived','published','discarded')) AND
    (to_state IS NULL OR to_state IN ('draft','active','inactive','archived','published','discarded')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE OR REPLACE FUNCTION cbms_commercial_catalogue_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Commercial catalogue history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER commercial_catalogue_history_immutable
    BEFORE UPDATE OR DELETE ON commercial_catalogue_history
    FOR EACH ROW EXECUTE FUNCTION cbms_commercial_catalogue_history_guard();
CREATE TRIGGER commercial_catalogue_history_no_truncate
    BEFORE TRUNCATE ON commercial_catalogue_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_commercial_catalogue_history_guard();
ALTER TABLE commercial_catalogues ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_catalogue_versions ENABLE ROW LEVEL SECURITY;
ALTER TABLE commercial_catalogue_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_catalogue_history_no_truncate ON commercial_catalogue_history;
DROP TRIGGER IF EXISTS commercial_catalogue_history_immutable ON commercial_catalogue_history;
DROP FUNCTION IF EXISTS cbms_commercial_catalogue_history_guard();
SQL);
        Schema::dropIfExists('commercial_catalogue_history');
        Schema::dropIfExists('commercial_catalogue_versions');
        Schema::dropIfExists('commercial_catalogues');
    }
};
