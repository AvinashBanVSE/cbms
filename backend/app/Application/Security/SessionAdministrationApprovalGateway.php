<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalPolicyStore;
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
use InvalidArgumentException;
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

    public function submit(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalRequestInput $input, #[SensitiveParameter] SessionAdministrationProof $proof): ApprovalSubmission
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $input, $proof): ?ApprovalSubmission {
            SecurityChangeFence::acquire();
            $this->assertIntentBoundary($actor, $operation, $intent, $input->creatorReference);
            $this->assertLifecycleBoundary($actor, $operation, $input->context);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->validateRequest($input->context, $intent->payload());
            $operation->validateRequest($input->context, $input->payload);
            $operation->assertActive($this->sessions);

            if (! $this->sessions->verifyOwningFactors($actor->account, $session, $secret, $proof)) {
                return null;
            }
            $context = $input->context;
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);

            try {
                return DB::transaction(fn () => $this->approvals->submit($input, $operation, (new ApprovalPolicyStore)->currentForContext($context)));
            } catch (ApprovalSecureError) {
                return null;
            }
        }, 3);

        return $result ?? throw new ApprovalSecureError;
    }

    public function decide(TrustedContext $reviewer, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext,
        string $requestId, ApprovalDecision $decision, #[SensitiveParameter] SessionAdministrationProof $proof): ApprovalRequestState
    {
        $requestId = $this->canonicalRequestId($requestId)->value;
        $result = DB::transaction(function () use ($reviewer, $session, $secret, $operation, $requestContext, $requestId, $decision, $proof): ?ApprovalRequestState {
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
            $operation->assertActive($this->sessions);
            if (! $this->sessions->verifyOwningFactors($reviewer->account, $session, $secret, $proof)) {
                return null;
            }

            try {
                return DB::transaction(fn () => $this->approvals->decide($requestId, $reviewer->account->value, $decision, $operation, $context));
            } catch (ApprovalSecureError) {
                return null;
            }
        }, 3);

        return $result ?? throw new ApprovalSecureError;
    }

    public function executeDirect(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestKey, bool $controlledRetry = false): string
    {
        return $this->executeWithFence(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestKey, $controlledRetry): string {
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->assertLifecycleBoundary($actor, $operation, $context);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->validateRequest($context, $intent->payload());

            return $operation->authenticated($actor, $session, $secret,
                function () use ($operation, $intent, $context, $requestKey, $controlledRetry): string {
                    $result = $this->approvals->executeDirect($context, $requestKey, $intent->payload(), $controlledRetry);
                    $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $context->operation)
                        ->where('context_key', $context->businessContext)->where('request_key', $requestKey)->value('id');
                    if (! is_string($attempt) || $operation->authoritativeOutcome($context, $intent->payload(), $attempt)->outcome !== 'success') {
                        throw new ApprovalSecureError;
                    }

                    return $result;
                });
        });
    }

    public function executeApproved(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestId, bool $controlledRetry = false): string
    {
        $requestId = $this->canonicalRequestId($requestId)->value;

        return $this->executeWithFence(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestId, $controlledRetry): string {
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->assertLifecycleBoundary($actor, $operation, $context);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->validateRequest($context, $intent->payload());

            return $operation->authenticated($actor, $session, $secret,
                fn (): string => DB::table('approval_requests')->where('id', $requestId)->value('state') === ApprovalRequestState::COMPLETED->value
                    ? $this->approvals->replayCompleted($requestId, $operation, $context)
                    : $this->approvals->execute($requestId, $operation, $context, $controlledRetry));
        });
    }

    /** Lifecycle authority is request-specific; the coordinator owns the durable transition. */
    public function withdraw(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId): void
    {
        $requestId = $this->canonicalRequestId($requestId)->value;
        DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId): void {
            SecurityChangeFence::acquire();
            $this->assertRequester($requestId, $actor);
            $context = $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: true);
            $this->approvals->withdraw($requestId, $operation, $context);
        }, 3);
    }

    /** Expiry remains available to an authenticated requester after ordinary authority is lost. */
    public function expire(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        ?CarbonImmutable $at = null): void
    {
        $requestId = $this->canonicalRequestId($requestId)->value;
        DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId, $at): void {
            SecurityChangeFence::acquire();
            $this->assertRequester($requestId, $actor);
            $context = $this->authenticatedLifecycleContext($actor, $session, $secret, $operation, $requestContext);
            $this->approvals->expire($requestId, $operation, $context, $at);
        }, 3);
    }

    /** Invalidation remains available to an authenticated requester after ordinary authority is lost. */
    public function invalidate(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        string $reason = 'current_requirements_failed'): void
    {
        $requestId = $this->canonicalRequestId($requestId)->value;
        DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId, $reason): void {
            SecurityChangeFence::acquire();
            $this->assertRequester($requestId, $actor);
            $context = $this->authenticatedLifecycleContext($actor, $session, $secret, $operation, $requestContext);
            $this->approvals->invalidate($requestId, $operation, $context, $reason);
        }, 3);
    }

    /** Reconciliation is an authenticated, current-authority operation and never performs a new mutation. */
    public function reconcile(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, ApprovalResolutionContext $requestContext, string $requestId,
        bool $retryPermitted = false): ExecutionEvidence
    {
        $requestId = $this->canonicalRequestId($requestId)->value;

        return DB::transaction(function () use ($actor, $session, $secret, $operation, $requestContext, $requestId, $retryPermitted): ExecutionEvidence {
            SecurityChangeFence::acquire();
            $this->assertRequester($requestId, $actor);
            $context = $this->currentRequesterContext($actor, $session, $secret, $operation, $requestContext, requiresCurrentAuthority: true);

            return $this->approvals->reconcile($requestId, $operation, $context, $retryPermitted);
        }, 3);
    }

    /** Reconcile a direct uncertain attempt without creating an Approval request. */
    public function reconcileDirect(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationApprovalOperation $operation, SessionAdministrationIntent $intent,
        ApprovalResolutionContext $context, string $requestKey, bool $retryPermitted = false): ExecutionEvidence
    {
        return DB::transaction(function () use ($actor, $session, $secret, $operation, $intent, $context, $requestKey, $retryPermitted): ExecutionEvidence {
            SecurityChangeFence::acquire();
            $this->assertIntentBoundary($actor, $operation, $intent, $context->actorReference);
            $this->assertLifecycleBoundary($actor, $operation, $context);
            $this->authorizeSelection($actor, $session, $secret, $intent);
            $operation->validateRequest($context, $intent->payload());

            return $this->approvals->reconcileDirect($requestKey, $operation, $context, $intent->payload(), $retryPermitted);
        }, 3);
    }

    /** Preserve durable uncertainty/cutoff evidence before surfacing a secure execution failure. */
    private function executeWithFence(\Closure $callback): string
    {
        /** @var ApprovalSecureError|null $failure */
        $failure = null;
        $outcome = DB::transaction(function () use ($callback, &$failure): ?string {
            $failure = null;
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

    private function assertRequester(string $id, TrustedContext $actor): void
    {
        $id = $this->canonicalRequestId($id)->value;
        if (! DB::table('approval_requests')->where('id', $id)->where('requester_reference', $actor->account->value)
            ->where('business_context', $actor->context->value)->exists()) {
            throw new ApprovalSecureError;
        }
    }

    private function canonicalRequestId(string $id): CanonicalIdentifier
    {
        try {
            return CanonicalIdentifier::fromString($id);
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
    }

    private function assertLifecycleBoundary(TrustedContext $actor, SessionAdministrationApprovalOperation $operation,
        ApprovalResolutionContext $context): void
    {
        if ($actor->context->value !== $context->businessContext || $actor->account->value !== $context->actorReference || $operation->identity() !== $context->operation) {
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
