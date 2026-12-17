<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalService;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;

/** One registry per intent. No credentials or selection survive in a shared registry. */
final readonly class SessionAdministrationApprovals
{
    public function __construct(
        private CentralAuthorization $authorization,
        private DataProtectionAccess $protection,
        private SessionLedger $sessions,
        private SessionAdministrationApprovalContext $contexts,
        private SessionAdministrationReviewerCandidates $candidates,
        private AdministrativeSessionOperations $writer,
        private ExecutionTransaction $execution,
    ) {}

    /** @return array{SessionAdministrationApprovalGateway,SessionAdministrationApprovalOperation,ApprovalResolutionContext} */
    public function bind(CanonicalIdentifier $requester, RoleOwner $working, SessionAdministrationIntent $intent,
        ?SessionAdministrationExecutionBinding $execution = null): array
    {
        return DB::transaction(function () use ($requester, $working, $intent, $execution): array {
            SecurityChangeFence::acquire();
            $context = $this->contexts->current($requester, $working, $intent->operation, $intent->account, $intent->targets);
            $review = new SessionAdministrationReviewerBinding($this->candidates, $this->protection, $this->authorization,
                $working, $context, $intent->operation, $intent->account, $intent->targets);
            $operation = new SessionAdministrationApprovalOperation($intent, $requester, $working, $this->contexts,
                $review, $this->writer, $execution);
            $operation->validateRequest($context, $intent->payload());
            $registry = new ApprovalOperationRegistry($this->authorization->operationRegistry());
            $registry->register($operation);
            $service = new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry);

            return [new SessionAdministrationApprovalGateway($service, $this->authorization, $this->protection, $this->sessions),
                $operation, $context];
        }, 3);
    }
}
