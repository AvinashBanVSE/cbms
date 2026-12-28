<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedKnowledgeArticleOperations;
use App\Application\Support\AuthorizedMajorIncidentOperations;
use App\Application\Support\AuthorizedSupportProblemOperations;
use App\Application\Support\KnowledgeArticleLedger;
use App\Application\Support\KnowledgeArticleState;
use App\Application\Support\MajorIncidentLedger;
use App\Application\Support\MajorIncidentState;
use App\Application\Support\SupportProblemLedger;
use App\Application\Support\SupportProblemState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportOperationalOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_incident_problem_and_article_operations_use_exact_support_bindings(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['record_family'] ?? null) !== 'support'
                    || ! in_array($after['record_type'] ?? null,
                        ['major_incident', 'support_problem', 'knowledge_article'], true)) {
                    throw new InvalidArgumentException('Support operational binding unavailable.');
                }
            }
        };
        $incidents = new AuthorizedMajorIncidentOperations(new MajorIncidentLedger(), $guard);
        $problems = new AuthorizedSupportProblemOperations(new SupportProblemLedger(), $guard);
        $articles = new AuthorizedKnowledgeArticleOperations(new KnowledgeArticleLedger(), $guard);
        $incident = CanonicalIdentifier::generate();
        $problem = CanonicalIdentifier::generate();
        $article = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($incidents, $problems, $articles, $incident, $problem, $article, $actor): void {
            $incidents->create(
                $incident, 'INC-000003', 'service:identity', 'P2', 'Identity incident.',
                'Investigation started.', CanonicalIdentifier::generate(), 'major-incident-key-3', $actor,
                'authorized incident create',
            );
            $incidents->transition(
                $incident, 1, MajorIncidentState::Investigating, 'Investigating.',
                'incident-evidence-3', $actor, 'authorized incident investigate',
            );
            $problems->create(
                $problem, 'PRB-000002', 'service:identity', 'Identity problem.',
                'Investigation started.', CanonicalIdentifier::generate(), 'support-problem-key-2', $actor,
                'authorized problem create',
            );
            $problems->transition(
                $problem, 1, SupportProblemState::Investigating, 'Investigating.', null,
                'problem-evidence-3', $actor, 'authorized problem investigate',
            );
            $articles->createDraft(
                $article, 'identity-help', 'ART-000002', 1, 'faq', 'global',
                'authenticated-users', null, 'Identity help', 'Use the protected identity flow.',
                'knowledge-article-key-2', $actor, 'authorized article create',
            );
            $articles->transition(
                $article, 1, KnowledgeArticleState::Published, 'article-review-3', $actor,
                'authorized article publish',
            );
        });

        self::assertSame([
            'support_major_incidents.create', 'support_major_incidents.transition',
            'support_problems.create', 'support_problems.transition',
            'support_knowledge_articles.create', 'support_knowledge_articles.transition',
        ], $guard->operations);
    }
}
