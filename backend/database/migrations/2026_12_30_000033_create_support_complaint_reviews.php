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
        Schema::create('support_complaint_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->string('complaint_reference', 80)->unique();
            $table->string('complaint_kind', 30);
            $table->string('restricted_queue_reference', 150);
            $table->string('reviewer_reference', 150);
            $table->string('accused_actor_reference', 150);
            $table->string('conflict_fence_reference', 150);
            $table->string('disclosure_scope_reference', 150);
            $table->string('review_purpose', 100);
            $table->string('independent_authority_reference', 150);
            $table->string('idempotency_key', 200)->unique();
            $table->string('actor_reference', 150);
            $table->string('reason', 500);
            $table->timestampTz('created_at', 6);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
            $table->index(['ticket_id', 'complaint_kind', 'restricted_queue_reference']);
        });

        DB::unprepared(<<<'SQL'
ALTER TABLE support_complaint_reviews ADD CONSTRAINT support_complaint_review_shape CHECK (
    length(btrim(complaint_reference)) > 0 AND complaint_kind IN ('service_concern','security_concern') AND
    length(btrim(restricted_queue_reference)) > 0 AND length(btrim(reviewer_reference)) > 0 AND
    length(btrim(accused_actor_reference)) > 0 AND reviewer_reference <> accused_actor_reference AND
    length(btrim(conflict_fence_reference)) > 0 AND length(btrim(disclosure_scope_reference)) > 0 AND
    length(btrim(review_purpose)) > 0 AND length(btrim(independent_authority_reference)) > 0 AND
    length(btrim(idempotency_key)) > 0 AND length(btrim(actor_reference)) > 0 AND length(btrim(reason)) > 0
);
ALTER TABLE support_complaint_reviews ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('support_complaint_reviews');
    }
};
