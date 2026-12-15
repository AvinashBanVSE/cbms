<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Authorization\AuthorityEvidence;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Current-factor and field-Clearance binding; configured reviewer-required changes remain non-serving. */
final readonly class DatabaseConfigurationSafeguards implements SecurityPolicySafeguards, SessionPolicySafeguards
{
    public function __construct(
        private DatabaseConfigurationFreshProof $freshProof,
        private DataProtectionAccess $protection,
        private ApprovalPolicyResolver $approvals,
    ) {}

    public function assertFreshProof(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, #[SensitiveParameter] SessionAdministrationProof $freshProof): void
    {
        $this->freshProof->verify($actor, $session, $secret, $freshProof);
    }

    public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, SessionPolicyOperation|SecurityPolicyOperation $operation,
        #[SensitiveParameter] SessionAdministrationProof $freshProof, RoleOwner $target,
        string $fingerprint, EffectiveGrant $grant, CanonicalIdentifier $attempt): array
    {
        return $this->verify($actor, $session, $secret, $operation, $freshProof, $target, $fingerprint, $grant, $attempt);
    }

    /** @return array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier} */
    private function verify(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionPolicyOperation|SecurityPolicyOperation $operation, #[SensitiveParameter] SessionAdministrationProof $freshProof,
        RoleOwner $target, string $fingerprint, EffectiveGrant $grant, CanonicalIdentifier $attempt): array
    {
        AuthorityEvidence::requireTransaction();
        SecurityChangeFence::assertHeld();
        CanonicalIdentifier::fromString($attempt->value);
        $requestBinding = hash('sha256', json_encode([
            $actor->account->value, $actor->context->value, $session->value,
        ], JSON_THROW_ON_ERROR));
        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1
            || ! DB::table('execution_attempts')->where('id', $attempt->value)->where('owner', 'security')
                ->where('operation', $operation->value)->where('context_key', $target->id->value)
                ->where('fingerprint', $fingerprint)->where('request_binding', $requestBinding)
                ->where('status', 'pending')->exists()) {
            throw new InvalidArgumentException('Configuration execution attempt is unavailable.');
        }
        $proof = $this->freshProof->verify($actor, $session, $secret, $freshProof);
        $this->protection->assertConfigurationWrite($actor, $session, $secret, $target, $operation, $grant);
        $context = $this->approvalContext($actor, $target, $operation, $grant);
        ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
        $resolution = $this->approvals->resolve($context, (new ApprovalPolicyStore)->currentForContext($context));
        if ($resolution->required && $grant->protected === null) {
            throw new InvalidArgumentException('Configuration Approval requires reviewer-bound execution.');
        }

        return ['proof' => $proof, 'approval' => null];
    }

    private function approvalContext(TrustedContext $actor, RoleOwner $target,
        SessionPolicyOperation|SecurityPolicyOperation $operation, EffectiveGrant $grant): ApprovalResolutionContext
    {
        $working = (new AuthorityScope)->resolve($actor->context);
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $actor->account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $working->type)->where('role.owner_id', $working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        return ApprovalResolutionContext::fromVerifiedFacts(
            $actor->account->value, $working->type, $working->id->value, $operation->value, $target->id->value,
            $roles, [$target->id->value], facts: [], protectedOwner: $grant->protected !== null,
            governingEntity: $working->id->value,
        );
    }
}
