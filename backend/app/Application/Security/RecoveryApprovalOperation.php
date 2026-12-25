<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\AtomicNoncommitProbe;
use App\Application\Approval\DirectExecutionOutcome;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\GovernanceBinding;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Authorization\AdministrativePathGuard;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

final class RecoveryApprovalOperation implements AdministrativeRecoveryEffects, ApprovalOperationContract, AtomicNoncommitProbe, DirectExecutionOutcome, ReviewerAuthorityBinding
{
    use GovernanceBinding;

    private readonly RoleOwner $working;

    private readonly int $transaction;

    /** @var (Closure():array{id:CanonicalIdentifier,temporary:string})|null */
    private ?Closure $issue = null;

    private ?string $attempt = null;

    private ?string $temporary = null;

    private function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly RecoveryCommand $command,
        private readonly CanonicalIdentifier $requester,
        private readonly TrustedContext $actor,
        private readonly CanonicalIdentifier $session,
        private readonly ?string $requestId,
        private readonly AdministrativePathGuard $lockout,
        private readonly RecoveryEvents $events,
    ) {
        $this->working = (new AuthorityScope)->resolve($actor->context);
        $this->transaction = $this->transactionId();
    }

    public static function authenticate(CentralAuthorization $authorization, SessionLedger $sessions,
        RestrictedProofs $proofs, AdministrativePathGuard $lockout, RecoveryEvents $events, RecoveryCommand $command,
        CanonicalIdentifier $requester, TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ?string $requestId, bool $review): ?self
    {
        SecurityChangeFence::assertHeld();
        $authorization->assertAuthenticated($actor, $session, $secret);
        if ($review === ($actor->account == $requester)) {
            throw new ApprovalSecureError;
        }
        $operation = new self($authorization, $command, $requester, $actor, $session, $requestId, $lockout, $events);
        if ($review) {
            return $sessions->verifyOwningFactors($actor->account, $session, $secret, $proof)
                ? $operation : null;
        }
        $writer = new AdministrativeRecovery($authorization, $sessions, $proofs, $operation);
        $operation->issue = $writer->issuer($actor, $session, $secret, $proof->password, $proof->mfaCode,
            $command->subject, $command->purpose, $command->reason);

        return $operation->issue === null ? null : $operation;
    }

    public function conditionParameters(): array
    {
        return ['recovery_purpose' => new ApprovalConditionParameter(ApprovalConditionType::ENUM,
            [ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS, ApprovalConditionOperator::IN],
            array_column(AdministrativeRecoveryPurpose::cases(), 'value'))];
    }

    private function resolve(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        $this->command->assertTarget(false);
        if ($review && $account == $this->requester) {
            throw new ApprovalSecureError;
        }
        $grant = $this->authorization->recoveryCandidate($account, $this->working->id, $this->command->subject, $review);
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $this->working->type)->where('role.owner_id', $this->working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        return ApprovalResolutionContext::fromVerifiedFacts($account->value, $this->working->type, $this->working->id->value,
            $this->identity(), $this->command->target(), $roles, [$this->command->target()],
            ['recovery_purpose' => $this->command->purpose->value], $grant->protected !== null, $this->working->id->value);
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
        $this->command->assertTarget(true);
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        $issue = $this->issue ?? throw new ApprovalSecureError;
        $this->issue = null;
        $this->attempt = $attemptId;
        try {
            $handover = $issue();
            $this->temporary = $handover['temporary'];
        } finally {
            $this->attempt = null;
        }

        return new ExecutionOutcome($handover['id']->value, [...$this->command->payload(), 'flow' => $handover['id']->value,
            'command_hash' => hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))]);
    }

    public function verify(TrustedContext $actor, CanonicalIdentifier $session, CanonicalIdentifier $target,
        AdministrativeRecoveryPurpose $purpose, string $reason): void
    {
        $this->command->assertTarget(true);
        if ($actor != $this->actor || $session != $this->session || $target != $this->command->subject
            || $purpose !== $this->command->purpose || $reason !== $this->command->reason || $this->attempt === null
            || ! DB::table('execution_attempts')->where('id', $this->attempt)->where('owner', 'Approval')
                ->where('operation', $this->identity())->where('context_key', $this->working->id->value)
                ->where('status', 'pending')->exists()) {
            throw new ApprovalSecureError;
        }
    }

    public function initiated(TrustedContext $actor, CanonicalIdentifier $account, CanonicalIdentifier $flow,
        AdministrativeRecoveryPurpose $purpose, string $reason): void
    {
        if ($actor != $this->actor || $account != $this->command->subject
            || $purpose !== $this->command->purpose || $reason !== $this->command->reason) {
            throw new ApprovalSecureError;
        }
        $this->lockout->assertPreserved();
        $this->events->initiated($this->command, $this->requester, $flow, $this->attempt ?? throw new ApprovalSecureError);
    }

    public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void
    {
        $this->events->completed($account, $flow, $purpose);
    }

    public function provesNoncommit(string $attemptId): bool
    {
        SecurityChangeFence::assertHeld();
        $this->command->assertTarget(true);

        // Issuance necessarily advances the locked credential generation and writes the start event.
        return ! DB::table('mandatory_audit')->where('facts->approval_attempt', $attemptId)->exists()
            && ! DB::table('restricted_security_flows')->where('user_id', $this->command->target())
                ->where('purpose', 'credential-recovery')->where('credential_generation', '>', $this->command->generation)->exists();
    }

    public function directOutcome(ApprovalResolutionContext $context, array $payload, CanonicalIdentifier $attempt): ExecutionEvidence
    {
        SecurityChangeFence::assertHeld();
        $this->validateRequest($context, $payload);
        $now = CarbonImmutable::now();
        $audit = DB::table('mandatory_audit')->where('owner', 'security')->where('event', 'security.recovery_initiated')
            ->where('facts->approval_attempt', $attempt->value)->get(['facts']);
        foreach ($audit as $row) {
            $facts = is_string($row->facts) ? json_decode($row->facts, true) : null;
            try {
                $flow = is_array($facts) && is_string($facts['flow'] ?? null)
                    ? CanonicalIdentifier::fromString($facts['flow']) : null;
            } catch (InvalidArgumentException) {
                return ExecutionEvidence::unauthorizedMutation($now, 'recovery-direct-evidence-mismatch');
            }
            if ($flow === null || ($facts['account'] ?? null) !== $this->command->subject->value
                || ($facts['purpose'] ?? null) !== $this->command->purpose->value) {
                return ExecutionEvidence::unauthorizedMutation($now, 'recovery-direct-evidence-mismatch');
            }
            $committed = DB::table('execution_attempts')->where('owner', 'security')->where('operation', 'security.recovery_initiated')
                ->where('context_key', $this->command->subject->value)->where('request_key', $flow->value)
                ->where('status', 'committed')->where('outcome_key', $flow->value)->first(['completed_at']);
            if ($committed !== null && is_string($committed->completed_at) && $this->events->exists($this->command->subject, $flow, $this->command->purpose)) {
                $at = CarbonImmutable::parse($committed->completed_at);

                return ExecutionEvidence::success($at, $at, $flow->value);
            }
        }
        if (DB::table('restricted_security_flows')->where('user_id', $this->command->target())
            ->where('purpose', 'credential-recovery')->where('credential_generation', '>', $this->command->generation)->exists()
            || DB::table('mandatory_audit')->where('attempt_id', $attempt->value)->exists()
            || DB::table('durable_outbox')->where('attempt_id', $attempt->value)->exists()) {
            return ExecutionEvidence::unauthorizedMutation($now, 'recovery-direct-evidence-mismatch');
        }

        return ExecutionEvidence::noSuccess($now, 'recovery-direct-no-commit');
    }

    private function hasHistory(string $result): bool
    {
        try {
            return $this->events->exists($this->command->subject, CanonicalIdentifier::fromString($result), $this->command->purpose);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function takeTemporary(): ?string
    {
        $value = $this->temporary;
        $this->temporary = null;

        return $value;
    }
}
