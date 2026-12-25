<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Authorization\AuthorityEvidence;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Current-factor and field-Clearance binding; approved writes require the coordinator’s live outer attempt. */
final class DatabaseConfigurationSafeguards implements SecurityPolicySafeguards, SessionPolicySafeguards
{
    private ?CanonicalIdentifier $verifiedProof = null;

    private ?TrustedContext $verifiedActor = null;

    private ?CanonicalIdentifier $verifiedSession = null;

    private ?SessionAdministrationProof $verifiedFactors = null;

    private ?string $verifiedSecret = null;

    private ?string $verifiedCommand = null;

    private ?CarbonImmutable $verifiedAt = null;

    private ?int $verifiedTransaction = null;

    private bool $consumed = false;

    private function __clone() {}

    public function __construct(
        private readonly DatabaseConfigurationFreshProof $freshProof,
        private readonly DataProtectionAccess $protection,
        private readonly ApprovalPolicyResolver $approvals,
    ) {}

    /** One exact same-transaction writer consumes this private factor binding; no authority is issued. */
    public function authenticate(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ConfigurationCommand $command): ?self
    {
        SecurityChangeFence::assertHeld();
        if ($this->verifiedTransaction !== null) {
            throw new InvalidArgumentException('Configuration proof binding is already issued.');
        }
        $reference = $this->freshProof->attempt($actor, $session, $secret, $proof);
        if ($reference === null) {
            return null;
        }
        $bound = clone $this;
        $bound->verifiedProof = $reference;
        $bound->verifiedActor = $actor;
        $bound->verifiedSession = $session;
        $bound->verifiedFactors = $proof;
        $bound->verifiedSecret = hash('sha256', $secret);
        $bound->verifiedCommand = $command->fingerprint;
        $bound->verifiedAt = CarbonImmutable::now();
        $bound->verifiedTransaction = $this->transactionId();

        return $bound;
    }

    private function transactionId(): int
    {
        SecurityChangeFence::assertHeld();
        $id = DB::scalar('SELECT txid_current()');

        return is_numeric($id) ? (int) $id : throw new InvalidArgumentException('Configuration transaction unavailable.');
    }

    private function consume(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, ?ConfigurationCommand $command = null): CanonicalIdentifier
    {
        if ($this->consumed || $this->verifiedProof === null || $this->verifiedActor != $actor || $this->verifiedSession != $session
            || $this->verifiedFactors !== $proof || $this->verifiedSecret === null
            || ! hash_equals($this->verifiedSecret, hash('sha256', $secret))
            || ($command !== null && $this->verifiedCommand !== $command->fingerprint)
            || $this->verifiedTransaction !== $this->transactionId() || $this->verifiedAt === null
            || now()->lt($this->verifiedAt) || now()->gt($this->verifiedAt->addMinutes(5))) {
            throw new InvalidArgumentException('Configuration proof binding unavailable.');
        }
        $this->consumed = true;

        return $this->verifiedProof;
    }

    public function assertFreshProof(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, #[SensitiveParameter] SessionAdministrationProof $freshProof): void
    {
        $this->consume($actor, $session, $secret, $freshProof);
    }

    public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, SessionPolicyChange|SecurityPolicyChange $change,
        #[SensitiveParameter] SessionAdministrationProof $freshProof, RoleOwner $target,
        string $fingerprint, EffectiveGrant $grant, CanonicalIdentifier $attempt): array
    {
        return $this->verify($actor, $session, $secret, $change, $freshProof, $target, $fingerprint, $grant, $attempt);
    }

    /** @return array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier} */
    private function verify(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionPolicyChange|SecurityPolicyChange $change, #[SensitiveParameter] SessionAdministrationProof $freshProof,
        RoleOwner $target, string $fingerprint, EffectiveGrant $grant, CanonicalIdentifier $attempt): array
    {
        $command = new ConfigurationCommand($target, $change);
        $operation = $change->operation;
        AuthorityEvidence::requireTransaction();
        SecurityChangeFence::assertHeld();
        CanonicalIdentifier::fromString($attempt->value);
        $requestBinding = hash('sha256', json_encode([
            $actor->account->value, $actor->context->value, $session->value,
        ], JSON_THROW_ON_ERROR));
        if ($fingerprint !== $command->fingerprint
            || ! DB::table('execution_attempts')->where('id', $attempt->value)->where('owner', 'security')
                ->where('operation', $operation->value)->where('context_key', $target->id->value)
                ->where('fingerprint', $fingerprint)->where('request_binding', $requestBinding)
                ->where('status', 'pending')->exists()) {
            throw new InvalidArgumentException('Configuration execution attempt is unavailable.');
        }
        $proof = $this->consume($actor, $session, $secret, $freshProof, $command);
        $required = $this->requiresApproval($actor, $session, $secret, $command, $grant);
        $key = DB::table('execution_attempts')->where('id', $attempt->value)->value('request_key');
        $approval = null;
        if (is_string($key) && str_starts_with($key, 'approval:')) {
            try {
                $outer = CanonicalIdentifier::fromString(substr($key, 9));
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException('Configuration approval is unavailable.');
            }
            /** @var object{id:string,request_binding:?string}|null $request */
            $request = DB::table('execution_attempts as attempt')
                ->join('approval_requests as request', 'request.request_key', '=', 'attempt.request_key')
                ->where('attempt.id', $outer->value)->where('attempt.owner', 'Approval')->where('attempt.status', 'pending')
                ->where('attempt.operation', $operation->value)->where('attempt.context_key', $actor->context->value)
                ->whereColumn('request.operation', 'attempt.operation')->whereColumn('request.business_context', 'attempt.context_key')
                ->whereColumn('request.payload_hash', 'attempt.fingerprint')->where('request.state', 'approved')
                ->where('request.requester_reference', $actor->account->value)->where('request.target_reference', $target->id->value)
                ->whereRaw('request.frozen_payload = CAST(? AS jsonb)', [json_encode($command->payload(), JSON_THROW_ON_ERROR)])
                ->first(['request.id', 'attempt.request_binding']);
            if (! $required || $request === null
                || $request->request_binding !== hash('sha256', 'approval-request:'.$request->id)) {
                throw new InvalidArgumentException('Configuration approval is unavailable.');
            }
            $approval = CanonicalIdentifier::fromString($request->id);
        } elseif ($required) {
            throw new InvalidArgumentException('Configuration Approval requires reviewer-bound execution.');
        }

        return ['proof' => $proof, 'approval' => $approval];
    }

    public function assertReplay(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        ConfigurationCommand $command, EffectiveGrant $grant, string $key): void
    {
        if ($this->requiresApproval($actor, $session, $secret, $command, $grant) || str_starts_with($key, 'approval:')) {
            throw new InvalidArgumentException('Configuration replay requires reviewer-bound execution.');
        }
        $id = DB::table('execution_attempts')->where('owner', 'security')->where('operation', $command->change->operation->value)
            ->where('context_key', $command->target->id->value)->where('request_key', $key)->whereRaw('id::text = outcome_key')->value('id');
        if (! is_string($id)) {
            throw new InvalidArgumentException('Configuration replay unavailable.');
        }
        $command->assertCommitted($id, $actor->account->value, $actor->context->value, null);
    }

    private function requiresApproval(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        ConfigurationCommand $command, EffectiveGrant $grant): bool
    {
        $this->protection->assertConfigurationWrite($actor, $session, $secret, $command->target, $command->change->operation, $grant);
        $context = self::approvalContext($actor->account, $actor->context, $command, $grant);
        ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
        try {
            app(ApprovalService::class)->assertEffectsAvailable($command->effects());
        } catch (ApprovalSecureError) {
            throw new InvalidArgumentException('Configuration outcome unresolved.');
        }
        $resolution = $this->approvals->resolve($context, (new ApprovalPolicyStore)->currentForContext($context), ConfigurationCommand::parameters());

        return $resolution->required && $grant->protected === null;
    }

    public static function approvalContext(CanonicalIdentifier $account, CanonicalIdentifier $context, ConfigurationCommand $command, EffectiveGrant $grant): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        $target = $command->target;
        $operation = $command->change->operation;
        $working = (new AuthorityScope)->resolve($context);
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $working->type)->where('role.owner_id', $working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        return ApprovalResolutionContext::fromVerifiedFacts(
            $account->value, $working->type, $working->id->value, $operation->value, $target->id->value,
            $roles, [$target->id->value], facts: ['setting_count' => count($command->change->values)], protectedOwner: $grant->protected !== null,
            governingEntity: $working->id->value,
        );
    }
}
