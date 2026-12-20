<?php

declare(strict_types=1);

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_notice_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('intent_id')->unique();
            $table->uuid('account_id');
            $table->string('purpose', 64);
            $table->string('channel', 16);
            $table->string('state', 16);
            $table->string('suppression_reason', 64)->nullable();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->foreign('intent_id')->references('id')->on('required_recovery_communication_intents')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('user_masters')->restrictOnDelete();
        });

        Schema::create('recovery_notice_delivery_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('delivery_id');
            $table->uuid('intent_id');
            $table->uuid('account_id');
            $table->smallInteger('sequence');
            $table->string('from_state', 16)->nullable();
            $table->string('to_state', 16);
            $table->string('reason', 64);
            $table->timestampTz('recorded_at', 6);
            $table->unique(['delivery_id', 'sequence']);
            $table->unique(['delivery_id', 'to_state']);
            $table->foreign('delivery_id')->references('id')->on('recovery_notice_deliveries')->restrictOnDelete();
            $table->foreign('intent_id')->references('id')->on('required_recovery_communication_intents')->restrictOnDelete();
            $table->foreign('account_id')->references('id')->on('user_masters')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE recovery_notice_deliveries ADD CONSTRAINT recovery_notice_delivery_shape
    CHECK (purpose = 'security.recovery_notice' AND channel = 'email'
       AND ((state = 'pending' AND suppression_reason IS NULL)
         OR (state = 'suppressed' AND suppression_reason IS NOT NULL
             AND suppression_reason IN ('eligible_email_unavailable', 'qualified_route_unavailable'))));
ALTER TABLE recovery_notice_deliveries ENABLE ROW LEVEL SECURITY;
ALTER TABLE recovery_notice_delivery_history ADD CONSTRAINT recovery_notice_delivery_history_shape
    CHECK ((sequence = 1 AND from_state IS NULL AND to_state = 'pending' AND reason = 'intent_created')
        OR (sequence = 2 AND from_state = 'pending' AND to_state = 'suppressed'
            AND reason IN ('eligible_email_unavailable', 'qualified_route_unavailable')));
ALTER TABLE recovery_notice_delivery_history ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_recovery_notice_delivery_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Recovery Notice Delivery history is append only'; END IF;
    IF NOT EXISTS (
        SELECT 1 FROM recovery_notice_deliveries d
        WHERE d.id = NEW.delivery_id AND d.intent_id = NEW.intent_id AND d.account_id = NEW.account_id
          AND d.purpose = 'security.recovery_notice' AND d.channel = 'email'
          AND ((NEW.from_state IS NULL AND NEW.to_state = 'pending' AND d.state = 'pending')
            OR (NEW.from_state = 'pending' AND NEW.to_state = 'suppressed' AND d.state = 'pending'
                AND EXISTS (SELECT 1 FROM recovery_notice_delivery_outcomes o
                    WHERE o.intent_id = NEW.intent_id AND o.account_id = NEW.account_id
                      AND o.purpose = d.purpose AND o.channel = d.channel
                      AND o.result = 'not_dispatched' AND o.reason = NEW.reason)))
    ) THEN RAISE EXCEPTION 'Recovery Notice Delivery history requires its exact current transition'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER recovery_notice_delivery_history_guard
    BEFORE INSERT OR UPDATE OR DELETE ON recovery_notice_delivery_history
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_delivery_history_guard();
CREATE TRIGGER recovery_notice_delivery_history_no_truncate
    BEFORE TRUNCATE ON recovery_notice_delivery_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_recovery_notice_delivery_history_guard();

CREATE FUNCTION cbms_recovery_notice_delivery_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.state <> 'pending' OR NEW.suppression_reason IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM required_recovery_communication_intents i
            WHERE i.id = NEW.intent_id AND i.account_id = NEW.account_id AND i.message_purpose = NEW.purpose
        ) THEN RAISE EXCEPTION 'Recovery Notice Delivery must begin Pending for its exact intent and Account'; END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF OLD.state <> 'pending' OR NEW.state <> 'suppressed'
           OR NEW.id IS DISTINCT FROM OLD.id OR NEW.intent_id IS DISTINCT FROM OLD.intent_id
           OR NEW.account_id IS DISTINCT FROM OLD.account_id OR NEW.purpose IS DISTINCT FROM OLD.purpose
           OR NEW.channel IS DISTINCT FROM OLD.channel OR NEW.created_at IS DISTINCT FROM OLD.created_at
           OR NEW.suppression_reason IS NULL OR NOT EXISTS (
               SELECT 1 FROM recovery_notice_delivery_outcomes o
               WHERE o.intent_id = NEW.intent_id AND o.account_id = NEW.account_id
                 AND o.purpose = NEW.purpose AND o.channel = NEW.channel
                 AND o.result = 'not_dispatched' AND o.reason = NEW.suppression_reason
           ) OR NOT EXISTS (
               SELECT 1 FROM recovery_notice_delivery_history h
               WHERE h.delivery_id = NEW.id AND h.intent_id = NEW.intent_id AND h.account_id = NEW.account_id
                 AND h.from_state = OLD.state AND h.to_state = NEW.state AND h.reason = NEW.suppression_reason
           ) THEN RAISE EXCEPTION 'Recovery Notice Delivery suppression requires its exact durable outcome and history'; END IF;
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Recovery Notice Delivery history is append only';
END $$;
CREATE TRIGGER recovery_notice_delivery_guard
    BEFORE INSERT OR UPDATE OR DELETE ON recovery_notice_deliveries
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_delivery_guard();
CREATE TRIGGER recovery_notice_delivery_no_truncate
    BEFORE TRUNCATE ON recovery_notice_deliveries
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_recovery_notice_delivery_guard();

CREATE FUNCTION cbms_recovery_notice_delivery_commit_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM required_recovery_communication_intents i
        JOIN durable_outbox o ON o.id = i.outbox_event_id
        JOIN execution_attempts a ON a.id = o.attempt_id
        JOIN mandatory_audit u ON u.attempt_id = a.id
        JOIN recovery_notice_delivery_history h ON h.delivery_id = NEW.id
        WHERE i.id = NEW.intent_id AND i.account_id = NEW.account_id AND i.message_purpose = NEW.purpose
          AND o.owner = 'security' AND o.event = 'security.recovery_completed'
          AND a.owner = 'security' AND a.operation = 'security.recovery_completed'
          AND a.status = 'committed' AND a.context_key = NEW.account_id::text
          AND u.owner = 'security' AND u.event = a.operation AND u.context_key = NEW.account_id::text
          AND h.intent_id = NEW.intent_id AND h.account_id = NEW.account_id AND h.to_state = 'pending'
    ) THEN RAISE EXCEPTION 'Recovery Notice Delivery requires its exact committed recovery event and audit'; END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER recovery_notice_delivery_commit_guard
    AFTER INSERT ON recovery_notice_deliveries DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_delivery_commit_guard();
SQL);

        DB::table('required_recovery_communication_intents')->where('message_purpose', 'security.recovery_notice')
            ->orderBy('id')->chunk(250, function ($intents): void {
                foreach ($intents as $intent) {
                    $deliveryId = CanonicalIdentifier::generate();
                    DB::table('recovery_notice_deliveries')->insert([
                        'id' => $deliveryId->value,
                        'intent_id' => $intent->id,
                        'account_id' => $intent->account_id,
                        'purpose' => 'security.recovery_notice',
                        'channel' => 'email',
                        'state' => 'pending',
                        'suppression_reason' => null,
                        'created_at' => $intent->recorded_at,
                        'updated_at' => $intent->recorded_at,
                    ]);
                    DB::table('recovery_notice_delivery_history')->insert([
                        'id' => CanonicalIdentifier::generate()->value,
                        'delivery_id' => $deliveryId->value,
                        'intent_id' => $intent->id,
                        'account_id' => $intent->account_id,
                        'sequence' => 1,
                        'from_state' => null,
                        'to_state' => 'pending',
                        'reason' => 'intent_created',
                        'recorded_at' => $intent->recorded_at,
                    ]);
                    $outcome = DB::table('recovery_notice_delivery_outcomes')->where('intent_id', $intent->id)
                        ->where('account_id', $intent->account_id)->where('purpose', 'security.recovery_notice')
                        ->where('channel', 'email')->where('result', 'not_dispatched')->first(['reason', 'recorded_at']);
                    if ($outcome !== null) {
                        DB::table('recovery_notice_delivery_history')->insert([
                            'id' => CanonicalIdentifier::generate()->value,
                            'delivery_id' => $deliveryId->value,
                            'intent_id' => $intent->id,
                            'account_id' => $intent->account_id,
                            'sequence' => 2,
                            'from_state' => 'pending',
                            'to_state' => 'suppressed',
                            'reason' => $outcome->reason,
                            'recorded_at' => $outcome->recorded_at,
                        ]);
                        DB::table('recovery_notice_deliveries')->where('id', $deliveryId->value)->update([
                            'state' => 'suppressed',
                            'suppression_reason' => $outcome->reason,
                            'updated_at' => $outcome->recorded_at,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS recovery_notice_delivery_commit_guard ON recovery_notice_deliveries;
DROP FUNCTION IF EXISTS cbms_recovery_notice_delivery_commit_guard();
DROP TRIGGER IF EXISTS recovery_notice_delivery_no_truncate ON recovery_notice_deliveries;
DROP TRIGGER IF EXISTS recovery_notice_delivery_guard ON recovery_notice_deliveries;
DROP FUNCTION IF EXISTS cbms_recovery_notice_delivery_guard();
DROP TRIGGER IF EXISTS recovery_notice_delivery_history_no_truncate ON recovery_notice_delivery_history;
DROP TRIGGER IF EXISTS recovery_notice_delivery_history_guard ON recovery_notice_delivery_history;
DROP FUNCTION IF EXISTS cbms_recovery_notice_delivery_history_guard();
SQL);
        Schema::dropIfExists('recovery_notice_delivery_history');
        Schema::dropIfExists('recovery_notice_deliveries');
    }
};
