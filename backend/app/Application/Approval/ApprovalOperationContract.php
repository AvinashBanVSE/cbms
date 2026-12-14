<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Application\Execution\ExecutionOutcome;

/** Development-controlled operation boundary; it does not grant Permission or replace CentralAuthorization. */
interface ApprovalOperationContract
{
    public function identity(): string;

    public function version(): int;

    public function permissionReference(): string;

    public function reviewerBinding(): ReviewerAuthorityBinding;

    /** @return array<string,ApprovalConditionParameter> Exact development-registered condition parameters. */
    public function conditionParameters(): array;

    /** Current authoritative requester context, or null when it cannot be resolved. */
    public function currentRequesterContext(ApprovalResolutionContext $actorContext, string $requesterReference): ?ApprovalResolutionContext;

    /**
     * Authorizes a lifecycle operation through the owning domain's trusted authority.
     * Exact request binding alone is not lifecycle authority.
     */
    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void;

    /** @param array<string,mixed> $payload */
    public function validateRequest(ApprovalResolutionContext $context, array $payload): void;

    /** @param array<string,mixed> $payload */
    public function revalidate(ApprovalResolutionContext $context, array $payload): void;

    /** @param array<string,mixed> $payload */
    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome;

    /** @param array<string,mixed> $payload */
    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence;
}
