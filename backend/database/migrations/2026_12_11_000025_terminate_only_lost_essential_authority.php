<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION cbms_authority_terminal_event() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE authority record;
DECLARE cutoff timestamptz;
BEGIN
    IF NEW.state IS NOT DISTINCT FROM OLD.state THEN RETURN NULL; END IF;
    IF TG_TABLE_NAME = 'user_masters' THEN
        IF NEW.state <> 'Terminated' THEN RETURN NULL; END IF;
        cutoff := NEW.lifecycle_at;
    ELSE
        IF NEW.state <> 'Closed' THEN RETURN NULL; END IF;
        cutoff := NEW.lifecycle_effective_at;
    END IF;
    FOR authority IN
        UPDATE authorization_restrictions
        SET state=CASE WHEN ends_at <= cutoff THEN 'Expired' ELSE 'Terminated' END, version=version+1
        WHERE state IN ('Scheduled','Active','Suspended') AND
            ((TG_TABLE_NAME='user_masters' AND subject_id=NEW.id)
            OR (TG_TABLE_NAME='business_entities' AND NEW.id IN (context_id,governor_id)))
        RETURNING *
    LOOP
        INSERT INTO authorization_authority_history VALUES
            (authority.id,authority.version,NULL,'dependency-terminal','Essential account or governing context ended',to_jsonb(authority),cutoff);
    END LOOP;
    FOR authority IN
        UPDATE authorization_delegations
        SET state=CASE WHEN ends_at <= cutoff THEN 'Expired' ELSE 'Terminated' END, version=version+1
        WHERE state IN ('Scheduled','Active','Suspended') AND
            ((TG_TABLE_NAME='user_masters' AND NEW.id IN (issuer_id,recipient_id))
            OR (TG_TABLE_NAME='business_entities' AND (NEW.id IN (issuer_context_id,recipient_context_id)
                OR (targets ? NEW.id::text AND NOT EXISTS (
                    SELECT FROM jsonb_array_elements_text(targets) t
                    WHERE coalesce((SELECT state FROM business_entities b WHERE b.id::text=t.value),'Active') <> 'Closed'
                )))))
        RETURNING *
    LOOP
        INSERT INTO authorization_authority_history VALUES
            (authority.id,authority.version,NULL,'dependency-terminal','Essential account or governing context ended',to_jsonb(authority),cutoff);
    END LOOP;
    RETURN NULL;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Authority terminal evidence requires governed recovery.');
    }
};
