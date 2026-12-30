<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_support_sla_thresholds_unique(thresholds jsonb)
RETURNS boolean LANGUAGE sql IMMUTABLE AS $$
    SELECT (
        SELECT COUNT(*) FROM jsonb_array_elements_text(thresholds) AS item(value)
    ) = (
        SELECT COUNT(DISTINCT value::numeric)
        FROM jsonb_array_elements_text(thresholds) AS item(value)
    )
$$;
ALTER TABLE support_sla_policy_versions ADD CONSTRAINT support_sla_policy_thresholds_unique
    CHECK (cbms_support_sla_thresholds_unique(warning_thresholds));
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE support_sla_policy_versions
    DROP CONSTRAINT IF EXISTS support_sla_policy_thresholds_unique;
DROP FUNCTION IF EXISTS cbms_support_sla_thresholds_unique(jsonb);
SQL);
    }
};
