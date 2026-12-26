<?php

declare(strict_types=1);

use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('intent_id')->unique();
            $table->string('template_identity', 128);
            $table->smallInteger('template_version');
            $table->string('channel', 16);
            $table->string('purpose', 64);
            $table->string('language', 8);
            $table->string('content_format', 32);
            $table->char('content_hash', 64);
            $table->timestampTz('created_at', 6);
            $table->foreign('intent_id')->references('id')->on('required_recovery_communication_intents')->restrictOnDelete();
        });

        DB::table('required_recovery_communication_intents')->orderBy('id')->chunk(250, function ($intents): void {
            foreach ($intents as $intent) {
                DB::table('communication_messages')->insert([
                    'id' => CanonicalIdentifier::generate()->value,
                    'intent_id' => $intent->id,
                    'template_identity' => RecoveryNoticePurposeContract::IDENTITY,
                    'template_version' => RecoveryNoticePurposeContract::VERSION,
                    'channel' => RecoveryNoticePurposeContract::CHANNEL,
                    'purpose' => RecoveryNoticePurposeContract::PURPOSE,
                    'language' => RecoveryNoticePurposeContract::LANGUAGE,
                    'content_format' => 'plain_text',
                    'content_hash' => hash('sha256', RecoveryNoticePurposeContract::CONTENT),
                    'created_at' => $intent->recorded_at,
                ]);
            }
        });

        Schema::table('recovery_notice_deliveries', function (Blueprint $table): void {
            $table->uuid('message_id')->nullable();
        });

        DB::statement(<<<'SQL'
UPDATE recovery_notice_deliveries d
SET message_id = m.id
FROM communication_messages m
WHERE m.intent_id = d.intent_id
SQL);

        DB::unprepared(<<<'SQL'
ALTER TABLE recovery_notice_deliveries ALTER COLUMN message_id SET NOT NULL;
ALTER TABLE recovery_notice_deliveries ADD CONSTRAINT recovery_notice_delivery_message_fk
    FOREIGN KEY (message_id) REFERENCES communication_messages(id) ON DELETE RESTRICT;

ALTER TABLE communication_messages ADD CONSTRAINT communication_message_shape
    CHECK (template_identity = 'security.recovery_notice' AND template_version > 0
       AND channel = 'email' AND purpose = 'security.recovery_notice'
       AND language = 'en' AND content_format = 'plain_text'
       AND content_hash ~ '^[0-9a-f]{64}$');
ALTER TABLE communication_messages ENABLE ROW LEVEL SECURITY;

CREATE FUNCTION cbms_communication_message_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' OR NEW.template_identity <> 'security.recovery_notice'
       OR NEW.template_version <> 1 OR NEW.channel <> 'email'
       OR NEW.purpose <> 'security.recovery_notice' OR NEW.language <> 'en'
       OR NEW.content_format <> 'plain_text' OR NEW.content_hash !~ '^[0-9a-f]{64}$'
       OR NOT EXISTS (
           SELECT 1 FROM required_recovery_communication_intents i
           WHERE i.id = NEW.intent_id AND i.message_purpose = NEW.purpose
       ) THEN
        RAISE EXCEPTION 'Communication Message must bind the exact protected-purpose contract';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER communication_message_guard
    BEFORE INSERT OR UPDATE OR DELETE ON communication_messages
    FOR EACH ROW EXECUTE FUNCTION cbms_communication_message_guard();
CREATE TRIGGER communication_message_no_truncate
    BEFORE TRUNCATE ON communication_messages
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_communication_message_guard();

CREATE FUNCTION cbms_recovery_notice_delivery_message_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM communication_messages m
        JOIN required_recovery_communication_intents i ON i.id = m.intent_id
        WHERE m.id = NEW.message_id AND m.intent_id = NEW.intent_id
          AND i.account_id = NEW.account_id AND i.message_purpose = NEW.purpose
          AND m.channel = NEW.channel AND m.purpose = NEW.purpose
    ) THEN
        RAISE EXCEPTION 'Recovery Notice Delivery requires its exact immutable Message binding';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER recovery_notice_delivery_message_guard
    BEFORE INSERT OR UPDATE ON recovery_notice_deliveries
    FOR EACH ROW EXECUTE FUNCTION cbms_recovery_notice_delivery_message_guard();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS recovery_notice_delivery_message_guard ON recovery_notice_deliveries;
DROP FUNCTION IF EXISTS cbms_recovery_notice_delivery_message_guard();
DROP TRIGGER IF EXISTS communication_message_no_truncate ON communication_messages;
DROP TRIGGER IF EXISTS communication_message_guard ON communication_messages;
DROP FUNCTION IF EXISTS cbms_communication_message_guard();
ALTER TABLE recovery_notice_deliveries DROP CONSTRAINT IF EXISTS recovery_notice_delivery_message_fk;
SQL);
        Schema::table('recovery_notice_deliveries', function (Blueprint $table): void {
            $table->dropColumn('message_id');
        });
        Schema::dropIfExists('communication_messages');
    }
};
