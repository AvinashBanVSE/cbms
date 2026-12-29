<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_delivery_evidence
    DROP CONSTRAINT communication_notification_delivery_evidence_shape;
ALTER TABLE communication_notification_delivery_evidence ADD CONSTRAINT communication_notification_delivery_evidence_shape CHECK (
    evidence_type IN ('dispatch_submitted','submission_rejected','provider_accepted','provider_rejected','confirmed_delivered',
        'confirmed_non_delivery','internal_persistence_confirmed','outcome_unknown','conflicting') AND
    length(btrim(evidence_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0 AND jsonb_typeof(snapshot) = 'object'
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE communication_notification_delivery_evidence
    DROP CONSTRAINT communication_notification_delivery_evidence_shape;
ALTER TABLE communication_notification_delivery_evidence ADD CONSTRAINT communication_notification_delivery_evidence_shape CHECK (
    evidence_type IN ('dispatch_submitted','provider_accepted','provider_rejected','confirmed_delivered',
        'confirmed_non_delivery','internal_persistence_confirmed','outcome_unknown','conflicting') AND
    length(btrim(evidence_reference)) > 0 AND length(btrim(actor_reference)) > 0 AND
    length(btrim(reason)) > 0 AND jsonb_typeof(snapshot) = 'object'
);
SQL);
    }
};
