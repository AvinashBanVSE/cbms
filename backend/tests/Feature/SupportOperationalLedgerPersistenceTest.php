<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\KnowledgeArticleLedger;
use App\Application\Support\KnowledgeArticleState;
use App\Application\Support\MajorIncidentLedger;
use App\Application\Support\MajorIncidentState;
use App\Application\Support\SupportProblemLedger;
use App\Application\Support\SupportProblemState;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportOperationalLedgerPersistenceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_incident_and_problem_ledgers_persist_evidence_linked_lifecycles(): void
    {
        $incidents = new MajorIncidentLedger;
        $problems = new SupportProblemLedger;
        $incident = CanonicalIdentifier::generate();
        $problem = CanonicalIdentifier::generate();
        $coordinator = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($incidents, $problems, $incident, $problem, $coordinator, $actor): void {
            $incidents->materializeReported(
                $incident, 'INC-000001', 'service:payments', 'P1',
                'Payment service disruption.', 'Investigation started.', $coordinator,
                'major-incident-key-1', $actor, 'record major incident',
            );
            $incidents->transition(
                $incident, 1, MajorIncidentState::Investigating, 'Evidence collection started.',
                'incident-evidence-1', $actor, 'start incident investigation',
            );
            self::assertSame('investigating', DB::table('support_major_incidents')
                ->where('id', $incident->value)->value('state'));

            $problems->materializeIdentified(
                $problem, 'PRB-000001', 'service:payments', 'Recurring payment failure.',
                'Root-cause investigation pending.', $coordinator, 'support-problem-key-1', $actor,
                'record support problem',
            );
            $problems->transition(
                $problem, 1, SupportProblemState::Investigating, 'Investigation started.', null,
                'problem-evidence-1', $actor, 'start problem investigation',
            );
            $problems->transition(
                $problem, 2, SupportProblemState::KnownError, 'Known error documented.',
                'Payment gateway timeout under retry load.', 'problem-evidence-2', $actor,
                'record known error',
            );
            self::assertSame('Payment gateway timeout under retry load.', DB::table('support_problems')
                ->where('id', $problem->value)->value('root_cause'));
        });
    }

    public function test_knowledge_article_published_version_content_is_not_mutated_by_lifecycle(): void
    {
        $articles = new KnowledgeArticleLedger;
        $article = CanonicalIdentifier::generate();
        $author = CanonicalIdentifier::generate();

        DB::transaction(function () use ($articles, $article, $author): void {
            $articles->materializeDraft(
                $article, 'password-recovery', 'ART-000001', 1, 'troubleshooting',
                'global', 'authenticated-users', null, 'Password recovery',
                'Use the protected recovery flow.', 'knowledge-article-key-1', $author,
                'create knowledge draft',
            );
            $articles->transition(
                $article, 1, KnowledgeArticleState::Published, 'article-review-1', $author,
                'publish reviewed article',
            );
            $articles->transition(
                $article, 2, KnowledgeArticleState::Unpublished, 'article-review-2', $author,
                'unpublish superseded article',
            );

            $row = DB::table('support_knowledge_articles')->where('id', $article->value)->first();
            if ($row === null) {
                throw new InvalidArgumentException('Knowledge article row is unavailable.');
            }
            self::assertSame('unpublished', DatabaseRow::string($row, 'state'));
            self::assertSame('Use the protected recovery flow.', DatabaseRow::string($row, 'body'));
            self::assertSame(3, DatabaseRow::integer($row, 'revision'));
            self::assertSame(3, DB::table('support_knowledge_article_history')
                ->where('article_id', $article->value)->count());
        });
    }

    public function test_operational_ledgers_require_valid_transition_and_evidence(): void
    {
        $incidents = new MajorIncidentLedger;
        $incident = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($incidents, $incident, $actor): void {
            $incidents->materializeReported(
                $incident, 'INC-000002', 'service:identity', 'P2', 'Identity incident.',
                'Reported.', CanonicalIdentifier::generate(), 'major-incident-key-2', $actor,
                'record invalid transition source',
            );
            $incidents->transition(
                $incident, 1, MajorIncidentState::Closed, 'Closed without investigation.',
                'incident-evidence-2', $actor, 'reject invalid closure',
            );
        });
    }
}
