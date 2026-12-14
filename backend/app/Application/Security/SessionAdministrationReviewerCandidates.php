<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalReviewerSelectors;
use App\Application\Approval\ApprovalStage;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;

/** Current selected identities filtered by positive review authority; not a complete request-specific reviewer binding. */
final readonly class SessionAdministrationReviewerCandidates
{
    public function __construct(private ApprovalReviewerSelectors $selectors, private CentralAuthorization $authorization) {}

    /**
     * The owning authorized operation supplies exact server-resolved context and records.
     * Independent stage, segregation and sufficient protected projection checks remain mandatory before freezing.
     *
     * @param  list<CanonicalIdentifier>  $selection
     * @return list<array{kind: string, reference: string}>
     */
    public function resolve(ApprovalStage $stage, RoleOwner $context, SessionAdministrationOperation $operation,
        CanonicalIdentifier $account, array $selection): array
    {
        $eligible = [];
        foreach ($this->selectors->resolve($stage, $context) as $candidate) {
            if ($this->authorization->sessionReviewerCandidate(CanonicalIdentifier::fromString($candidate['reference']),
                $context, $operation, $account, $selection)) {
                $eligible[] = $candidate;
            }
        }

        return $eligible;
    }
}
