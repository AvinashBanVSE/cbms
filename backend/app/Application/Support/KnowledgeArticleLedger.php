<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists immutable knowledge versions and review-linked publication state. */
final readonly class KnowledgeArticleLedger
{
    public function __construct(private KnowledgeArticleLifecycle $lifecycle = new KnowledgeArticleLifecycle()) {}

    public function materializeDraft(
        CanonicalIdentifier $article,
        string $articleKey,
        string $articleReference,
        int $version,
        string $articleKind,
        string $publicationScopeReference,
        string $audienceReference,
        ?string $brandReference,
        string $title,
        string $body,
        string $idempotencyKey,
        CanonicalIdentifier $author,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($articleKey, 80, 'Knowledge article key is unavailable.');
        $this->requireReference($articleReference, 80, 'Knowledge article reference is unavailable.');
        if ($version < 1) {
            throw new InvalidArgumentException('Knowledge article version is unavailable.');
        }
        if (! in_array($articleKind, [
            'getting_started', 'troubleshooting', 'faq', 'guide', 'known_issue', 'internal_knowledge',
        ], true)) {
            throw new InvalidArgumentException('Knowledge article kind is unavailable.');
        }
        $this->requireReference($publicationScopeReference, 150, 'Knowledge article scope is unavailable.');
        $this->requireReference($audienceReference, 150, 'Knowledge article audience is unavailable.');
        if ($brandReference !== null) {
            $this->requireReference($brandReference, 150, 'Knowledge article brand is unavailable.');
        }
        $this->requireText($title, 'Knowledge article title is unavailable.');
        $this->requireText($body, 'Knowledge article body is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);

        $existing = DB::table('support_knowledge_articles')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $article->value || $existing->article_key !== $articleKey
                || $existing->article_reference !== $articleReference || (int) $existing->version !== $version
                || $existing->article_kind !== $articleKind || $existing->publication_scope_reference !== $publicationScopeReference
                || $existing->audience_reference !== $audienceReference || $existing->brand_reference !== $brandReference
                || $existing->title !== $title || $existing->body !== $body) {
                throw new InvalidArgumentException('Knowledge article idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('support_knowledge_articles')->where('id', $article->value)->exists()
            || DB::table('support_knowledge_articles')->where('article_reference', $articleReference)->exists()
            || DB::table('support_knowledge_articles')->where('article_key', $articleKey)->where('version', $version)->exists()) {
            throw new InvalidArgumentException('Knowledge article identity already exists.');
        }
        $now = now();
        DB::table('support_knowledge_articles')->insert([
            'id' => $article->value, 'article_key' => $articleKey, 'article_reference' => $articleReference,
            'version' => $version, 'article_kind' => $articleKind,
            'publication_scope_reference' => $publicationScopeReference,
            'audience_reference' => $audienceReference, 'brand_reference' => $brandReference,
            'title' => $title, 'body' => $body, 'state' => KnowledgeArticleState::Draft->value,
            'revision' => 1, 'evidence_reference' => null, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $author->value, 'reason' => $reason,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($article->value, 1, null, KnowledgeArticleState::Draft->value, $author, $reason,
            $this->historySnapshot($article->value, $articleKey, $articleReference, $version, $articleKind,
                $publicationScopeReference, $audienceReference, $brandReference, $title, $body,
                KnowledgeArticleState::Draft->value, 1, null));
    }

    public function transition(
        CanonicalIdentifier $article,
        int $expectedRevision,
        KnowledgeArticleState $next,
        string $evidenceReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReference($evidenceReference, 150, 'Knowledge article review evidence is unavailable.');
        $this->requireReason($reason);
        $row = DB::table('support_knowledge_articles')->where('id', $article->value)->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Knowledge article is unavailable or stale.');
        }
        $current = KnowledgeArticleState::tryFrom((string) $row->state);
        if ($current === null) {
            throw new InvalidArgumentException('Knowledge article transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        $revision = $expectedRevision + 1;
        $this->history((string) $row->id, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot((string) $row->id, (string) $row->article_key,
                (string) $row->article_reference, (int) $row->version, (string) $row->article_kind,
                (string) $row->publication_scope_reference, (string) $row->audience_reference,
                $row->brand_reference === null ? null : (string) $row->brand_reference,
                (string) $row->title, (string) $row->body, $next->value, $revision, $evidenceReference));
        DB::table('support_knowledge_articles')->where('id', $row->id)->update([
            'state' => $next->value, 'revision' => $revision, 'evidence_reference' => $evidenceReference,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $article): array
    {
        $this->requireTransaction();
        $row = DB::table('support_knowledge_articles')->where('id', $article->value)->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null)) {
            throw new InvalidArgumentException('Knowledge article is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'knowledge_article', 'record_id' => (string) $row->id,
            'article_key' => (string) $row->article_key, 'article_reference' => (string) $row->article_reference,
            'version' => (int) $row->version, 'publication_scope_reference' => (string) $row->publication_scope_reference,
            'state' => (string) $row->state, 'revision' => (int) $row->revision,
        ];
    }

    /** @return array<string,string|int|null> */
    private function historySnapshot(string $id, string $key, string $reference, int $version, string $kind,
        string $scope, string $audience, ?string $brand, string $title, string $body, string $state,
        int $revision, ?string $evidence): array
    {
        return [
            'id' => $id, 'article_key' => $key, 'article_reference' => $reference, 'version' => $version,
            'article_kind' => $kind, 'publication_scope_reference' => $scope,
            'audience_reference' => $audience, 'brand_reference' => $brand, 'title' => $title,
            'body' => $body, 'state' => $state, 'revision' => $revision, 'evidence_reference' => $evidence,
        ];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $article, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Knowledge article history is unavailable.', previous: $exception);
        }
        DB::table('support_knowledge_article_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'article_id' => $article,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason, 'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Knowledge article work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireText(string $value, string $message): void
    {
        if ($value === '' || trim($value) !== $value || str_contains($value, "\0")) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Knowledge article idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Knowledge article operation reason is invalid.');
        }
    }
}
