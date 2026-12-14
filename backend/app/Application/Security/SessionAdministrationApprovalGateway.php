<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalPolicy;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalSubmission;
use App\Application\Authorization\CentralAuthorization;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** Authenticated entry to the existing Approval coordinator; no HTTP or console route is registered here. */
final readonly class SessionAdministrationApprovalGateway
{
    public function __construct(
        private ApprovalService $approvals,
        private CentralAuthorization $authorization,
        private DataProtectionAccess $protection,
        private SessionLedger $sessions,
    ) {}

    /** @param iterable<ApprovalPolicy> $policies */
    public function submit(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalRequestInput $input, iterable $policies): ApprovalSubmission
    {
        return DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $input, $policies): ApprovalSubmission {
            SecurityChangeFence::acquire();
            if ($actor->account->value !== $input->creatorReference || $operation->identity() !== $intent->operation->value) {
                throw new ApprovalSecureError;
            }
            $selection = array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $intent->targets);
            $this->authorization->sessionRecords($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $this->protection->assertSessionWrite($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $operation->validateRequest($input->context, $input->payload);

            return $this->approvals->submit($input, $operation, $policies);
        }, 3);
    }

    public function decide(TrustedContext $reviewer, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext,
        string $requestId, ApprovalDecision $decision): ApprovalRequestState
    {
        return DB::transaction(function () use ($reviewer, $session, $secret, $operation, $requestContext, $requestId, $decision): ApprovalRequestState {
            SecurityChangeFence::acquire();
            $requester = $operation->currentRequesterContext($requestContext, $requestContext->actorReference);
            if ($requester === null || $requester->actorReference !== $requestContext->actorReference) {
                throw new ApprovalSecureError;
            }
            $context = ApprovalResolutionContext::fromVerifiedFacts(
                $reviewer->account->value, $requester->accountContext, $requester->businessContext,
                $requester->operation, $requester->targetReference, beneficiaryReferences: $requester->beneficiaryReferences,
                facts: $requester->facts, governingEntity: $requester->governingEntity,
            );
            $binding = $operation->reviewerBinding();
            if (! $binding instanceof SessionAdministrationReviewerBinding) {
                throw new ApprovalSecureError;
            }
            $binding->authorizeDecision($reviewer, $session, $secret, $context);

            return $this->approvals->decide($requestId, $reviewer->account->value, $decision, $operation, $context);
        }, 3);
    }

    public function executeDirect(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestKey): string
    {
        return DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestKey): string {
            SecurityChangeFence::acquire();
            if ($actor->account->value !== $context->actorReference || $operation->identity() !== $intent->operation->value) {
                throw new ApprovalSecureError;
            }
            $selection = array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $intent->targets);
            $this->authorization->sessionRecords($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $this->protection->assertSessionWrite($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $operation->assertFreshExecution($actor, $session, $secret, $this->sessions);
            $operation->validateRequest($context, $intent->payload());

            return $this->approvals->executeDirect($context, $requestKey, $intent->payload());
        }, 3);
    }

    public function executeApproved(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestId): string
    {
        return DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestId): string {
            SecurityChangeFence::acquire();
            if ($actor->account->value !== $context->actorReference || $operation->identity() !== $intent->operation->value) {
                throw new ApprovalSecureError;
            }
            $selection = array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $intent->targets);
            $this->authorization->sessionRecords($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $this->protection->assertSessionWrite($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $operation->assertFreshExecution($actor, $session, $secret, $this->sessions);
            $operation->validateRequest($context, $intent->payload());

            return $this->approvals->execute($requestId, $operation, $context);
        }, 3);
    }
}
