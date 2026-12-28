<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\KnowledgeArticleLifecycle;
use App\Application\Support\KnowledgeArticleState;
use App\Application\Support\MajorIncidentLifecycle;
use App\Application\Support\MajorIncidentState;
use App\Application\Support\SupportAttachmentLifecycle;
use App\Application\Support\SupportAttachmentState;
use App\Application\Support\SupportProblemLifecycle;
use App\Application\Support\SupportProblemState;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportOperationalLifecycleTest extends TestCase
{
    public function test_attachment_validation_and_quarantine_paths_are_explicit(): void
    {
        $lifecycle = new SupportAttachmentLifecycle();

        self::assertSame(SupportAttachmentState::Available,
            $lifecycle->transition(SupportAttachmentState::PendingValidation, SupportAttachmentState::Available));
        self::assertSame(SupportAttachmentState::Quarantined,
            $lifecycle->transition(SupportAttachmentState::Available, SupportAttachmentState::Quarantined));
        self::assertSame(SupportAttachmentState::Available,
            $lifecycle->transition(SupportAttachmentState::Quarantined, SupportAttachmentState::Available));
        self::assertSame(SupportAttachmentState::Removed,
            $lifecycle->transition(SupportAttachmentState::Rejected, SupportAttachmentState::Removed));
    }

    public function test_incident_and_problem_lifecycles_require_investigation_before_closure(): void
    {
        $incident = new MajorIncidentLifecycle();
        self::assertSame(MajorIncidentState::Investigating,
            $incident->transition(MajorIncidentState::Reported, MajorIncidentState::Investigating));
        self::assertSame(MajorIncidentState::Mitigated,
            $incident->transition(MajorIncidentState::Investigating, MajorIncidentState::Mitigated));
        self::assertSame(MajorIncidentState::Resolved,
            $incident->transition(MajorIncidentState::Mitigated, MajorIncidentState::Resolved));
        self::assertSame(MajorIncidentState::Closed,
            $incident->transition(MajorIncidentState::Resolved, MajorIncidentState::Closed));

        $problem = new SupportProblemLifecycle();
        self::assertSame(SupportProblemState::Investigating,
            $problem->transition(SupportProblemState::Identified, SupportProblemState::Investigating));
        self::assertSame(SupportProblemState::KnownError,
            $problem->transition(SupportProblemState::Investigating, SupportProblemState::KnownError));
        self::assertSame(SupportProblemState::Resolved,
            $problem->transition(SupportProblemState::KnownError, SupportProblemState::Resolved));
        self::assertSame(SupportProblemState::Closed,
            $problem->transition(SupportProblemState::Resolved, SupportProblemState::Closed));
    }

    public function test_knowledge_article_versions_can_be_published_unpublished_and_archived(): void
    {
        $lifecycle = new KnowledgeArticleLifecycle();

        self::assertSame(KnowledgeArticleState::Published,
            $lifecycle->transition(KnowledgeArticleState::Draft, KnowledgeArticleState::Published));
        self::assertSame(KnowledgeArticleState::Unpublished,
            $lifecycle->transition(KnowledgeArticleState::Published, KnowledgeArticleState::Unpublished));
        self::assertSame(KnowledgeArticleState::Published,
            $lifecycle->transition(KnowledgeArticleState::Unpublished, KnowledgeArticleState::Published));
        self::assertSame(KnowledgeArticleState::Archived,
            $lifecycle->transition(KnowledgeArticleState::Published, KnowledgeArticleState::Archived));
    }

    public function test_terminal_or_unsafe_operational_transitions_are_rejected(): void
    {
        $attempts = [
            static fn (): SupportAttachmentState => (new SupportAttachmentLifecycle())->transition(
                SupportAttachmentState::Available, SupportAttachmentState::PendingValidation,
            ),
            static fn (): MajorIncidentState => (new MajorIncidentLifecycle())->transition(
                MajorIncidentState::Reported, MajorIncidentState::Closed,
            ),
            static fn (): SupportProblemState => (new SupportProblemLifecycle())->transition(
                SupportProblemState::Identified, SupportProblemState::Closed,
            ),
            static fn (): KnowledgeArticleState => (new KnowledgeArticleLifecycle())->transition(
                KnowledgeArticleState::Archived, KnowledgeArticleState::Draft,
            ),
        ];
        $messages = [
            'Support attachment transition is unavailable.',
            'Major incident transition is unavailable.',
            'Support problem transition is unavailable.',
            'Knowledge article transition is unavailable.',
        ];

        foreach ($attempts as $index => $attempt) {
            try {
                $attempt();
                self::fail('Invalid operational support transition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($messages[$index], $exception->getMessage());
            }
        }
    }
}
