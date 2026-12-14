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
        return DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $input, $policies): ApprovalSubmission {
            SecurityChangeFence::acquire();
            $this->assertIntentBoundary($actor, $operation, $intent, $input->creatorReference);
            $this->authorizeSelection($actor, $session, $secret, $intent);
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
        return $this->executeWithFence(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestKey): string {
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->assertFreshExecution($actor, $session, $secret, $this->sessions);
            $operation->validateRequest($context, $intent->payload());

            return $this->approvals->executeDirect($context, $requestKey, $intent->payload());
        });
    }

    public function executeApproved(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestId): string
    {
        return $this->executeWithFence(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestId): string {
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->assertFreshExecution($actor, $session, $secret, $this->sessions);
            $operation->validateRequest($context, $intent->payload());

            return $this->approvals->execute($requestId, $operation, $context);
        });
    }

    /** Lifecycle authority is request-specific; the coordinator owns the durable transition. */
    public function withdraw(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId): void
    {
        DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId): void {
            SecurityChangeFence::acquire();
            $context = $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: true);
            $this->approvals->withdraw($requestId, $operation, $context);
        }, 3);
    }

    /** Expiry remains available to an authenticated requester after ordinary authority is lost. */
    public function expire(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        ?CarbonImmutable $at = null): void
    {
        DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId, $at): void {
            SecurityChangeFence::acquire();
            $context = $this->authenticatedLifecycleContext($actor, $session, $secret, $operation, $requestContext);
            $this->approvals->expire($requestId, $operation, $context, $at);
        }, 3);
    }

    /** Invalidation remains available to an authenticated requester after ordinary authority is lost. */
    public function invalidate(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        string $reason = 'current_requirements_failed'): void
    {
        DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId, $reason): void {
            SecurityChangeFence::acquire();
            $context = $this->authenticatedLifecycleContext($actor, $session, $secret, $operation, $requestContext);
            $this->approvals->invalidate($requestId, $operation, $context, $reason);
        }, 3);
    }

    /** Reconciliation is an authenticated, current-authority operation and never performs a new mutation. */
    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        bool $retryPermitted = false): ExecutionEvidence
    {
        return DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId, $retryPermitted): ExecutionEvidence {
            SecurityChangeFence::acquire();
            $context = $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: true);

            return $this->approvals->reconcile($requestId, $operation, $context, $retryPermitted);
        }, 3);
    }

    /** Preserve durable uncertainty/cutoff evidence before surfacing a secure execution failure. */
    private function executeWithFence(\Closure $callback): string
    {
        /** @var ApprovalSecureError|null $failure */
        $failure = null;
        $outcome = DB::transaction(function () use ($callback, &$failure): ?string {
            SecurityChangeFence::acquire();
            try {
                $outcome = $callback();
                if (! is_string($outcome)) {
                    throw new ApprovalSecureError;
                }

                return $outcome;
            } catch (ApprovalSecureError $error) {
                $failure = $error;

                return null;
            }
        }, 3);
        if ($failure instanceof ApprovalSecureError) {
            throw $failure;
        }
        if (! is_string($outcome)) {
            throw new ApprovalSecureError;
        }

        return $outcome;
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
