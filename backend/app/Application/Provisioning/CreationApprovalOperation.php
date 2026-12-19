<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\AtomicNoncommitProbe;
use App\Application\Approval\GovernanceBinding;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Closure;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final class CreationApprovalOperation implements ApprovalOperationContract, AtomicNoncommitProbe, ReviewerAuthorityBinding
{
    use GovernanceBinding;

    private readonly RoleOwner $working;

    private readonly int $transaction;

    /** @param Closure():CanonicalIdentifier|null $write */
    private function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly CreationIntent $command,
        private readonly CanonicalIdentifier $requester,
        private readonly TrustedContext $actor,
        private readonly ?string $requestId,
        private readonly ?Closure $write,
    ) {
        $this->working = (new AuthorityScope)->resolve($actor->context);
        $this->transaction = $this->transactionId();
    }

    /** @param Closure():CanonicalIdentifier|null $write */
    public static function authenticate(CentralAuthorization $authorization, SessionLedger $sessions, CreationIntent $command,
        CanonicalIdentifier $requester, TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ?string $requestId, bool $review, ?Closure $write): ?self
    {
        SecurityChangeFence::assertHeld();
        if ($review === ($actor->account == $requester)) {
            throw new ApprovalSecureError;
        }
        if ($review) {
            $authorization->assertAuthenticated($actor, $session, $secret);
        } else {
            $authorization->creationAuthority($actor, $session, $secret, $command->plan);
        }

        return $sessions->verifyOwningFactors($actor->account, $session, $secret, $proof)
            ? new self($authorization, $command, $requester, $actor, $requestId, $write) : null;
    }

    public function conditionParameters(): array
    {
        return $this->command->parameters();
    }

    private function resolve(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        $plan = $this->command->plan;
        if ($review && ($account == $this->requester || $account == $plan->reuseAccount)) {
            throw new ApprovalSecureError;
        }
        $grant = $this->authorization->creationCandidate($account, $this->working->id, $plan, $review);

        return $this->command->context($account, $this->working, $grant->protected !== null);
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
        if (DB::table('business_entities')->where('id', $this->command->target())->exists()) {
            throw new ApprovalSecureError;
        }
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        if ($this->write === null || $this->requestId === null ||
            ! DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
                ->where('operation', $this->identity())->where('context_key', $context->businessContext)
                ->where('request_binding', hash('sha256', 'approval-request:'.$this->requestId))->where('status', 'pending')->exists()) {
            throw new ApprovalSecureError;
        }
        $result = ($this->write)();
        $this->validateRequest($context, $payload);
        if (! $this->hasHistory($result->value)) {
            throw new ApprovalSecureError;
        }

        return new ExecutionOutcome($result->value, ['command_hash' => hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))]);
    }

    public function provesNoncommit(string $attemptId): bool
    {
        SecurityChangeFence::assertHeld();

        // The domain ledger, business and allocations share the Approval savepoint.
        return $this->requestId !== null
            && ! DB::table('business_entities')->where('id', $this->command->target())->exists()
            && ! DB::table('execution_attempts')->where('owner', 'business-identity')
                ->where('request_key', $this->command->domainKey($this->requestId))->exists()
            && ! DB::table('capacity_allocations')->where('subject_key', $this->command->target())
                ->where('state', '<>', 'released')->exists();
    }

    private function hasHistory(string $result): bool
    {
        $plan = $this->command->plan;

        if ($this->requestId === null || $result !== $this->command->target()
            || ! DB::table('business_entities')->where('id', $result)->where('kind', $plan->kind->value)
                ->where('parent_organization_id', $plan->parent?->value)->exists()) {
            return false;
        }

        $attempt = DB::table('execution_attempts')->where('owner', 'business-identity')
            ->where('operation', $this->identity())->where('context_key', $this->working->id->value)
            ->where('request_key', $this->command->domainKey($this->requestId))
            ->where('fingerprint', $this->command->domainFingerprint($this->requestId))
            ->where('status', 'committed')->where('outcome_key', $result)->value('id');
        if (! is_string($attempt)) {
            return false;
        }
        $history = DB::table('mandatory_audit')->where('attempt_id', $attempt);

        return $history->count() === 1
            && $history->where('owner', 'business-identity')->where('event', $this->identity())
                ->where('actor_key', $this->requester->value)->where('context_key', $this->working->id->value)->exists();
    }
}
