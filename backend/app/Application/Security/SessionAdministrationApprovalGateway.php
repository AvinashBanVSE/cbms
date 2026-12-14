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
use App\Application\Approval\ExecutionEvidence;
use App\Application\Authorization\CentralAuthorization;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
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
        DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $input): void {
            SecurityChangeFence::acquire();
            $this->assertIntentBoundary($actor, $operation, $intent, $input->creatorReference);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->validateRequest($input->context, $input->payload);
        }, 3);

        return $this->approvals->submit($input, $operation, $policies);
    }

    public function decide(TrustedContext $reviewer, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext,
        string $requestId, ApprovalDecision $decision): ApprovalRequestState
    {
        $context = DB::transaction(function () use ($reviewer, $session, $secret, $operation, $requestContext): ApprovalResolutionContext {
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

            return $context;
        }, 3);

        return $this->approvals->decide($requestId, $reviewer->account->value, $decision, $operation, $context);
    }

    public function executeDirect(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestKey): string
    {
        DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $context): void {
            SecurityChangeFence::acquire();
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->assertFreshExecution($actor, $session, $secret, $this->sessions);
            $operation->validateRequest($context, $intent->payload());
        }, 3);

        return $this->approvals->executeDirect($context, $requestKey, $intent->payload());
    }

    public function executeApproved(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestId): string
    {
        DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $context): void {
            SecurityChangeFence::acquire();
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->assertFreshExecution($actor, $session, $secret, $this->sessions);
            $operation->validateRequest($context, $intent->payload());
        }, 3);

        return $this->approvals->execute($requestId, $operation, $context);
    }

    /** Lifecycle authority is request-specific; the coordinator owns the durable transition. */
    public function withdraw(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId): void
    {
        $context = $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: true);
        $this->approvals->withdraw($requestId, $operation, $context);
    }

    /** Expiry remains available to an authenticated requester after ordinary authority is lost. */
    public function expire(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        ?CarbonImmutable $at = null): void
    {
        $context = $this->authenticatedLifecycleContext($actor, $session, $secret, $operation, $requestContext);
        $this->approvals->expire($requestId, $operation, $context, $at);
    }

    /** Invalidation remains available to an authenticated requester after ordinary authority is lost. */
    public function invalidate(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        string $reason = 'current_requirements_failed'): void
    {
        $context = $this->authenticatedLifecycleContext($actor, $session, $secret, $operation, $requestContext);
        $this->approvals->invalidate($requestId, $operation, $context, $reason);
    }

    /** Reconciliation is an authenticated, current-authority operation and never performs a new mutation. */
    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        bool $retryPermitted = false): ExecutionEvidence
    {
        $context = $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: true);

        return $this->approvals->reconcile($requestId, $operation, $context, $retryPermitted);
    }

    private function currentRequesterContext(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, bool $requiresCurrentAuthority): ApprovalResolutionContext
    {
        $context = DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requiresCurrentAuthority): ApprovalResolutionContext {
            SecurityChangeFence::acquire();
            $this->assertLifecycleBoundary($actor, $operation, $requestContext);
            $this->authorization->assertAuthenticated($actor, $session, $secret);
            if (! $requiresCurrentAuthority) {
                return $requestContext;
            }
            $current = $operation->currentRequesterContext($requestContext, $actor->account->value);
            if ($current === null) {
                throw new ApprovalSecureError;
            }

            return $current;
        }, 3);

        return $context;
    }

    private function authenticatedLifecycleContext(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext): ApprovalResolutionContext
    {
        return $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: false);
    }

    private function assertLifecycleBoundary(TrustedContext $actor, SessionAdministrationApprovalOperation $operation,
        ApprovalResolutionContext $context): void
    {
        if ($actor->account->value !== $context->actorReference || $operation->identity() !== $context->operation) {
            throw new ApprovalSecureError;
        }
    }

    private function assertIntentBoundary(TrustedContext $actor, SessionAdministrationApprovalOperation $operation,
        SessionAdministrationIntent $intent, string $actorReference): void
    {
        if ($actor->account->value !== $actorReference || $operation->identity() !== $intent->operation->value) {
            throw new ApprovalSecureError;
        }
    }

    private function authorizeSelection(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
        SessionAdministrationIntent $intent): void
    {
        $selection = array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $intent->targets);
        $this->authorization->sessionRecords($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
        $this->protection->assertSessionWrite($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
    }
}
