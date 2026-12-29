<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_catalogue_versions
    DROP CONSTRAINT commercial_catalogue_version_shape;
ALTER TABLE commercial_catalogue_versions
    ALTER COLUMN definition TYPE json USING definition::json;
ALTER TABLE commercial_catalogue_versions
    ADD CONSTRAINT commercial_catalogue_version_shape CHECK (
        version > 0 AND revision > 0 AND state IN ('draft','published','discarded') AND
        json_typeof(definition) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
    );
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE commercial_catalogue_versions
    DROP CONSTRAINT commercial_catalogue_version_shape;
ALTER TABLE commercial_catalogue_versions
    ALTER COLUMN definition TYPE jsonb USING definition::jsonb;
ALTER TABLE commercial_catalogue_versions
    ADD CONSTRAINT commercial_catalogue_version_shape CHECK (
        version > 0 AND revision > 0 AND state IN ('draft','published','discarded') AND
        jsonb_typeof(definition) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
    );
SQL);
    }
};
