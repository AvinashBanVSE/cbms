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
        Schema::create('support_major_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('incident_reference', 80)->unique();
            $table->string('affected_scope_reference', 150);
            $table->string('severity', 2);
            $table->text('summary');
            $table->text('current_sanitized_update');
            $table->string('coordinator_reference', 150);
            $table->string('state', 30)->default('reported');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('evidence_reference', 150)->nullable();
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('reported_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['state', 'updated_at']);
        });
        Schema::create('support_major_incident_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('incident_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('incident_id')->references('id')->on('support_major_incidents')->restrictOnDelete();
            $table->unique(['incident_id', 'revision']);
        });

        Schema::create('support_problems', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('problem_reference', 80)->unique();
            $table->string('affected_scope_reference', 150);
            $table->text('summary');
            $table->text('root_cause')->nullable();
            $table->text('current_update');
            $table->string('coordinator_reference', 150);
            $table->string('state', 30)->default('identified');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('evidence_reference', 150)->nullable();
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('identified_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['state', 'updated_at']);
        });
        Schema::create('support_problem_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('problem_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('problem_id')->references('id')->on('support_problems')->restrictOnDelete();
            $table->unique(['problem_id', 'revision']);
        });

        Schema::create('support_knowledge_articles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('article_key', 80);
            $table->string('article_reference', 80)->unique();
            $table->unsignedBigInteger('version');
            $table->string('article_kind', 30);
            $table->string('publication_scope_reference', 150);
            $table->string('audience_reference', 150);
            $table->string('brand_reference', 150)->nullable();
            $table->text('title');
            $table->text('body');
            $table->string('state', 30)->default('draft');
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('evidence_reference', 150)->nullable();
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique(['article_key', 'version']);
            $table->index(['publication_scope_reference', 'state']);
        });
        Schema::create('support_knowledge_article_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('article_id');
            $table->unsignedBigInteger('revision');
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30);
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->jsonb('snapshot');
            $table->timestampTz('recorded_at', 6);
            $table->foreign('article_id')->references('id')->on('support_knowledge_articles')->restrictOnDelete();
            $table->unique(['article_id', 'revision']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_major_incidents ADD CONSTRAINT support_major_incident_shape CHECK (
    length(btrim(incident_reference)) > 0 AND length(btrim(affected_scope_reference)) > 0 AND
    severity IN ('P1','P2','P3','P4') AND length(btrim(summary)) > 0 AND
    length(btrim(current_sanitized_update)) > 0 AND length(btrim(coordinator_reference)) > 0 AND
    state IN ('reported','investigating','mitigated','resolved','closed','cancelled') AND revision > 0 AND
    (evidence_reference IS NULL OR length(btrim(evidence_reference)) > 0) AND
    (state = 'reported' OR evidence_reference IS NOT NULL) AND length(btrim(idempotency_key)) > 0 AND
    length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_major_incident_history ADD CONSTRAINT support_major_incident_history_shape CHECK (
    revision > 0 AND to_state IN ('reported','investigating','mitigated','resolved','closed','cancelled') AND
    (from_state IS NULL OR from_state IN ('reported','investigating','mitigated','resolved','closed','cancelled')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_problems ADD CONSTRAINT support_problem_shape CHECK (
    length(btrim(problem_reference)) > 0 AND length(btrim(affected_scope_reference)) > 0 AND
    length(btrim(summary)) > 0 AND length(btrim(current_update)) > 0 AND
    length(btrim(coordinator_reference)) > 0 AND state IN ('identified','investigating','known_error','resolved','closed','cancelled') AND
    (root_cause IS NULL OR length(btrim(root_cause)) > 0) AND
    (evidence_reference IS NULL OR length(btrim(evidence_reference)) > 0) AND
    revision > 0 AND (state = 'identified' OR evidence_reference IS NOT NULL) AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_problem_history ADD CONSTRAINT support_problem_history_shape CHECK (
    revision > 0 AND to_state IN ('identified','investigating','known_error','resolved','closed','cancelled') AND
    (from_state IS NULL OR from_state IN ('identified','investigating','known_error','resolved','closed','cancelled')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_knowledge_articles ADD CONSTRAINT support_knowledge_article_shape CHECK (
    length(btrim(article_key)) > 0 AND length(btrim(article_reference)) > 0 AND version > 0 AND
    article_kind IN ('getting_started','troubleshooting','faq','guide','known_issue','internal_knowledge') AND
    length(btrim(publication_scope_reference)) > 0 AND length(btrim(audience_reference)) > 0 AND
    length(btrim(title)) > 0 AND length(btrim(body)) > 0 AND state IN ('draft','published','unpublished','archived') AND
    (evidence_reference IS NULL OR length(btrim(evidence_reference)) > 0) AND
    revision > 0 AND (state = 'draft' OR evidence_reference IS NOT NULL) AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_knowledge_article_history ADD CONSTRAINT support_knowledge_article_history_shape CHECK (
    revision > 0 AND to_state IN ('draft','published','unpublished','archived') AND
    (from_state IS NULL OR from_state IN ('draft','published','unpublished','archived')) AND
    jsonb_typeof(snapshot) = 'object' AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
CREATE FUNCTION cbms_support_operational_history_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Support operational history is append only'; END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER support_major_incident_history_immutable
    BEFORE UPDATE OR DELETE ON support_major_incident_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_operational_history_guard();
CREATE TRIGGER support_major_incident_history_no_truncate
    BEFORE TRUNCATE ON support_major_incident_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_operational_history_guard();
CREATE TRIGGER support_problem_history_immutable
    BEFORE UPDATE OR DELETE ON support_problem_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_operational_history_guard();
CREATE TRIGGER support_problem_history_no_truncate
    BEFORE TRUNCATE ON support_problem_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_operational_history_guard();
CREATE TRIGGER support_knowledge_article_history_immutable
    BEFORE UPDATE OR DELETE ON support_knowledge_article_history
    FOR EACH ROW EXECUTE FUNCTION cbms_support_operational_history_guard();
CREATE TRIGGER support_knowledge_article_history_no_truncate
    BEFORE TRUNCATE ON support_knowledge_article_history
    FOR EACH STATEMENT EXECUTE FUNCTION cbms_support_operational_history_guard();
ALTER TABLE support_major_incidents ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_major_incident_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_problems ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_problem_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_knowledge_articles ENABLE ROW LEVEL SECURITY;
ALTER TABLE support_knowledge_article_history ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS support_knowledge_article_history_no_truncate ON support_knowledge_article_history;
DROP TRIGGER IF EXISTS support_knowledge_article_history_immutable ON support_knowledge_article_history;
DROP TRIGGER IF EXISTS support_problem_history_no_truncate ON support_problem_history;
DROP TRIGGER IF EXISTS support_problem_history_immutable ON support_problem_history;
DROP TRIGGER IF EXISTS support_major_incident_history_no_truncate ON support_major_incident_history;
DROP TRIGGER IF EXISTS support_major_incident_history_immutable ON support_major_incident_history;
DROP FUNCTION IF EXISTS cbms_support_operational_history_guard();
SQL);
        Schema::dropIfExists('support_knowledge_article_history');
        Schema::dropIfExists('support_knowledge_articles');
        Schema::dropIfExists('support_problem_history');
        Schema::dropIfExists('support_problems');
        Schema::dropIfExists('support_major_incident_history');
        Schema::dropIfExists('support_major_incidents');
    }
};
