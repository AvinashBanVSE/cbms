<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Configuration\SecurityPolicyOperation;
use App\Application\Configuration\SessionPolicyOperation;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionLedger;
use App\Domain\AccountIdentity\AccountState;
use App\Domain\AccountIdentity\AssociationAction;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Computes current positive authorization inside the owning operation transaction.
 * A result never constitutes approval, proof of a safe write, clearance, entitlement or serving readiness.
 */
final class CentralAuthorization
{
    public function __construct(
        private readonly OperationRegistry $operations,
        private readonly AuthorizationCatalogue $catalogue,
        private readonly AuthorityScope $scopes,
        private readonly SessionLedger $sessions,
        private readonly StructuralRecordValidator $records = new StructuralRecordValidator,
        private readonly IndependentGrant $independent = new IndependentGrant,
        private readonly AuthorityRestrictions $restrictions = new AuthorityRestrictions,
        private readonly AuthorityDelegations $delegations = new AuthorityDelegations,
    ) {}

    public function operationRegistry(): OperationRegistry
    {
        return $this->operations;
    }

    /**
     * Evaluate the exact business target of an owning operation. Domain-owned records are resolved
     * by the owning operation before use. Selectively bound operations have a dedicated entry path.
     */
    public function business(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $target,
    ): ?ProtectedRoleIdentity {
        return $this->businessGrant($actor, $session, $secret, $operation, $target)->protected;
    }

    /** Same evaluator as business(), with the exact source available for the owning operation's audit. */
    public function businessGrant(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $target,
    ): EffectiveGrant {
        [$working, $root] = $this->actor($actor, $session, $secret);
        if (str_starts_with($operation, 'clearances.') || str_starts_with($operation, 'classifications.')
            || str_starts_with($operation, 'roles.review_') || str_starts_with($operation, 'templates.review_')
            || str_starts_with($operation, 'assignments.review_') || str_starts_with($operation, 'associations.') || SessionPolicyOperation::tryFrom($operation) !== null
            || SecurityPolicyOperation::tryFrom($operation) !== null
            || str_starts_with($operation, 'security_policy.review_') || str_starts_with($operation, 'session_policy.review_')
            || in_array($operation, [...CreationPlan::OPERATIONS, ...CreationPlan::REVIEWS, 'accounts.lifecycle', 'accounts.recover', 'accounts.review_recovery', 'designations.replace'], true)) {
            $this->reject();
        }
        $business = $this->scopes->resolve($target);
        $permission = $this->permission($operation, $business, $working, $root, null);

        return $this->assertPositive($actor->account, $working, $business, $permission, $root);
    }

    /** Dedicated current management authority; operational delegation cannot supply it. */
    public function dataProtectionManagement(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        RoleOwner $owner,
        ?string $exactSource = null,
        ?CanonicalIdentifier $classificationTarget = null,
    ): EffectiveGrant {
        $this->assertAuthenticated($actor, $session, $secret);

        return $this->protectionCandidate($actor->account, $actor->context, $operation, $owner, $exactSource, $classificationTarget);
    }

    private function participantContext(CanonicalIdentifier $account, CanonicalIdentifier $context): RoleOwner
    {
        $this->requireTransaction();
        $working = $this->scopes->resolve($context);
        $home = $this->scopes->accountContext($account);
        if (SecurityAccounts::lock($account)->state !== 'Active'
            || ($home->id->value !== $working->id->value
                && (! $this->scopes->isDirectChild($home, $working) || ! $this->scopes->associated($account, $working)))) {
            $this->reject();
        }

        return $working;
    }

    /** Current authority for an Approval participant. Authentication is separately required at each interactive entry. */
    public function protectionCandidate(CanonicalIdentifier $account, CanonicalIdentifier $context, string $operation,
        RoleOwner $owner, ?string $exactSource = null, ?CanonicalIdentifier $classificationTarget = null): EffectiveGrant
    {
        $working = $this->participantContext($account, $context);
        $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $account) : null;
        $target = $this->scopes->resolve($owner->id);
        $review = in_array($operation, array_map(static fn (string $key): string => str_replace('.', '.review_', $key),
            FoundationAuthorization::PROTECTION_REVIEW_OPERATIONS), true);
        if ($target->type !== $owner->type || (! $review && ! in_array($operation, ['clearances.grant', 'clearances.modify',
            'clearances.expand', 'clearances.suspend', 'clearances.restore', 'clearances.revoke',
            'clearances.review', 'clearances.view', 'classifications.customize', 'classifications.review', 'classifications.view'], true))) {
            $this->reject();
        }
        $permission = $this->permission($operation, $target, $working, $root, null);
        if (str_starts_with($operation, 'classifications.')) {
            if ($classificationTarget === null || $target->type !== 'organization') {
                $this->reject();
            }
            $affected = $this->scopes->resolve($classificationTarget);
            if ($affected->id->value !== $target->id->value && ! $this->scopes->isDirectChild($target, $affected)) {
                $this->reject();
            }
            if ($root === null && (! $this->independent->inScope($account, $working, $affected)
                || $this->restrictions->blocks($account, $working, $affected, $permission))) {
                $this->reject();
            }
        }
        if ($root !== null) {
            return new EffectiveGrant('protected', $root->assignment->value, $root);
        }
        if (! $this->independent->inScope($account, $working, $target)
            || $this->restrictions->blocks($account, $working, $target, $permission)) {
            $this->reject();
        }
        $source = $this->independent->source($account, $working, $permission, exactSource: $exactSource);
        if ($source === null) {
            $this->reject();
        }

        return new EffectiveGrant('independent', $source);
    }

    /** A unit-specific Restoration Review also requires current authority Scope for the affected unit. */
    public function assertClearanceReviewScope(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, RoleOwner $owner, CanonicalIdentifier $affectedUnit): void
    {
        [$working, $root] = $this->actor($actor, $session, $secret);
        $target = $this->scopes->resolve($affectedUnit);
        $permission = $this->permission('clearances.review', $owner, $working, $root, null);
        if (! $this->scopes->isDirectChild($owner, $target)
            || ($root === null && (! $this->independent->inScope($actor->account, $working, $target)
                || $this->restrictions->blocks($actor->account, $working, $target, $permission)))) {
            $this->reject();
        }
    }

    /** @return list<string> Current eligible administrative Delegations for one Clearance capability. */
    public function clearanceDelegations(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        RoleOwner $owner,
    ): array {
        $this->assertAuthenticated($actor, $session, $secret);

        return $this->candidateDelegations($actor->account, $actor->context, $operation, $owner);
    }

    /** @return list<string> */
    public function candidateDelegations(CanonicalIdentifier $account, CanonicalIdentifier $context, string $operation, RoleOwner $owner): array
    {
        $working = $this->participantContext($account, $context);
        $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $account) : null;
        $target = $this->scopes->resolve($owner->id);
        if ($root !== null || $target->type !== $owner->type || ! str_starts_with($operation, 'clearances.')) {
            return [];
        }
        $permission = $this->permission($operation, $target, $working, null, null);
        if (! $this->independent->inScope($account, $working, $target)
            || $this->restrictions->blocks($account, $working, $target, $permission)) {
            return [];
        }

        return $this->delegations->effective($account, $working, $target, $permission, [$permission->value]);
    }

    /**
     * Configuration jurisdiction is independent of positive grants, target applicability
     * and per-setting eligibility. Only the owning transaction may use the result.
     *
     * @return array{permission: CanonicalIdentifier, grant: EffectiveGrant}
     */
    public function sessionPolicy(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SessionPolicyOperation $operation,
        RoleOwner $target,
    ): array {
        [$working, $root] = $this->actor($actor, $session, $secret);
        $current = $this->scopes->resolve($target->id);
        if ($target->type !== $current->type || ! in_array($current->type, $operation->targetKinds(), true)
            || ! $operation->permitsJurisdiction($working->type, $working->id->value === $current->id->value)) {
            $this->reject();
        }
        $permission = $this->permission($operation->value, $current, $working, $root, null);

        return ['permission' => $permission, 'grant' => $this->assertPositive($actor->account, $working, $current, $permission, $root)];
    }

    /**
     * Dedicated non-session security configuration jurisdiction; never a generic business grant.
     *
     * @return array{permission: CanonicalIdentifier, grant: EffectiveGrant}
     */
    public function securityPolicy(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SecurityPolicyOperation $operation,
        RoleOwner $target,
    ): array {
        [$working, $root] = $this->actor($actor, $session, $secret);
        $current = $this->scopes->resolve($target->id);
        if ($target->type !== $current->type || ! in_array($current->type, $operation->targetKinds(), true)
            || ! $operation->permitsJurisdiction($working->type, $working->id->value === $current->id->value)) {
            $this->reject();
        }
        $permission = $this->permission($operation->value, $current, $working, $root, null);

        return ['permission' => $permission, 'grant' => $this->assertPositive($actor->account, $working, $current, $permission, $root)];
    }

    /** Offline eligibility never authenticates a decision or authorizes a write. */
    public function policyCandidate(CanonicalIdentifier $account, RoleOwner $context, RoleOwner $target,
        SessionPolicyOperation|SecurityPolicyOperation $operation, bool $review): EffectiveGrant
    {
        $this->requireTransaction();
        $working = $this->scopes->resolve($context->id);
        $current = $this->scopes->resolve($target->id);
        $home = $this->scopes->accountContext($account);
        if (SecurityAccounts::lock($account)->state !== 'Active' || $working->type !== $context->type
            || ($home->id->value !== $working->id->value
                && (! $this->scopes->isDirectChild($home, $working) || ! $this->scopes->associated($account, $working)))
            || $target->type !== $current->type || ! in_array($current->type, $operation->targetKinds(), true)
            || ! $operation->permitsJurisdiction($working->type, $working->id->value === $current->id->value)) {
            $this->reject();
        }
        $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $account) : null;
        $key = $review ? $operation->reviewPermission() : $operation->value;
        $permission = $this->permission($key, $current, $working, $root, null);

        return $this->assertPositive($account, $working, $current, $permission, $root, allowDelegation: ! $review);
    }

    /** Intrinsic relinquishment verifies the exact current holder without granting business authority. */
    public function assertAuthenticated(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
    ): void {
        $this->actor($actor, $session, $secret);
    }

    public function assertDynamicRestriction(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $anchor,
    ): void {
        $grant = $this->businessGrant($actor, $session, $secret, 'restrictions.dynamic_manage', $anchor);
        $target = $this->scopes->resolve($anchor);
        if ($grant->protected === null && ($grant->source !== 'independent'
            || $actor->context->value !== $anchor->value || ! $this->scopes->initialOrganizationScope($actor->account, $target))) {
            $this->reject();
        }
    }

    /** Account-wide lifecycle authorization uses the same complete scope as session administration. */
    public function accountLifecycle(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $account,
    ): ?ProtectedRoleIdentity {
        return $this->accountAuthority($actor, $session, $secret, 'accounts.lifecycle', $account, null);
    }

    /** Positive authority only. Recovery proof, purpose, approval and writes belong to the recovery operation. */
    public function accountRecovery(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $account,
    ): ?ProtectedRoleIdentity {
        return $this->accountAuthority($actor, $session, $secret, 'accounts.recover', $account, null);
    }

    /** Resolve an Approval participant against the same jurisdiction, target and affected units as the writer. */
    public function recoveryCandidate(CanonicalIdentifier $account, CanonicalIdentifier $context,
        CanonicalIdentifier $subject, bool $review): EffectiveGrant
    {
        $working = $this->participantContext($account, $context);
        $target = $this->scopes->accountContext($subject);
        $this->assertRecoveryJurisdiction($account, $working, $target, $subject);
        $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $account) : null;

        return $this->accountGrant($account, $working, $target, $root,
            $review ? 'accounts.review_recovery' : 'accounts.recover', $subject, null);
    }

    /** Potential recovery path for lockout analysis. This entry never authenticates or authorizes a write. */
    public function independentRecoveryCandidate(CanonicalIdentifier $candidate, CanonicalIdentifier $subject, bool $mandatoryMfa): bool
    {
        $this->requireTransaction();
        try {
            SecurityAccounts::lockMany($candidate, $subject);
            $actor = SecurityAccounts::lock($candidate);
            $working = $this->scopes->accountContext($candidate);
            $target = $this->scopes->accountContext($subject);
            if ($working->type !== 'main' || $actor->state !== 'Active' || ! $actor->email_verified
                || (! $actor->email_login_enabled && (! $actor->username_login_enabled || $actor->username === null)
                    && (! $actor->mobile_login_enabled || ! $actor->mobile_verified || $actor->mobile === null))
                || ! DB::table('credential_identities')->where('user_id', $candidate->value)
                    ->whereNotNull('password_hash')->where('mfa_reenrollment_required', false)->exists()) {
                return false;
            }
            $protected = ProtectedRoleIdentity::current($working->id, $candidate);
            if (($mandatoryMfa || $protected !== null)
                && ! DB::table('totp_authenticators')->where('user_id', $candidate->value)->exists()) {
                return false;
            }
            $this->assertRecoveryJurisdiction($candidate, $working, $target, $subject);

            return $this->accountGrant($candidate, $working, $target, $protected, 'accounts.recover', $subject, null)->source !== 'delegated';
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Bind a regular replacement to the current designation and exact eligible successor. */
    public function designationReplacement(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $business,
        CanonicalIdentifier $incumbent,
        CanonicalIdentifier $successor,
        int $expectedVersion,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        SecurityAccounts::lockMany($actor->account, $incumbent, $successor);
        [$working, $root] = $this->actor($actor, $session, $secret);
        $target = $this->scopes->resolve($business);
        if (! in_array($target->type, ['provider', 'organization'], true) || $incumbent->value === $successor->value
            || ($working->type !== 'main' && ($working->id->value !== $target->id->value || $actor->account->value !== $incumbent->value))) {
            $this->reject();
        }
        $kind = $target->type === 'organization' ? 'customer' : 'provider';
        $designation = DB::table('administrative_designations')->where('context_kind', $kind)
            ->where('business_id', $business->value)->where('account_id', $incumbent->value)
            ->where('version', $expectedVersion)->lockForUpdate()->value('id');
        if (! is_string($designation) || SecurityAccounts::lock($successor)->state !== 'Active'
            || SecurityAccounts::binding($successor->value) !== ['kind' => $kind, 'business' => $business->value]
            || ! DB::table('credential_identities')->where('user_id', $successor->value)->whereNotNull('password_hash')->exists()) {
            $this->reject();
        }
        $permission = $this->permission('designations.replace', $target, $working, $root, null);
        $grant = $this->assertPositive($actor->account, $working, $target, $permission, $root);
        if ($working->type !== 'main' && $grant->source === 'delegated') {
            $this->reject();
        }

        return CanonicalIdentifier::fromString($designation);
    }

    /** Resolve exact unit authority for a change to one existing Customer Account's association. */
    public function unitAssociation(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $account,
        CanonicalIdentifier $unit,
        AssociationAction $action,
    ): void {
        $this->requireTransaction();
        SecurityAccounts::lockMany($actor->account, $account);
        [$working, $root] = $this->actor($actor, $session, $secret);
        $home = $this->scopes->accountContext($account);
        $target = $this->scopes->resolve($unit);
        if (! $this->scopes->isDirectChild($home, $target) || SecurityAccounts::lock($account)->state === 'Terminated'
            || ($working->type !== 'main' && ! in_array($working->id->value, [$home->id->value, $target->id->value], true))) {
            $this->reject();
        }
        $permission = $this->permission('associations.'.$action->value, $target, $working, $root, null);
        $this->assertPositive($actor->account, $working, $target, $permission, $root);
    }

    /** Admission before identity creation and before a committed result may be disclosed. */
    public function creationAuthority(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        CreationPlan $plan): EffectiveGrant
    {
        [$working, $root] = $this->actor($actor, $session, $secret, 'provisioning');

        return $this->creationGrant($actor->account, $working, $root, $plan, false);
    }

    public function creationCandidate(CanonicalIdentifier $account, CanonicalIdentifier $context, CreationPlan $plan, bool $review): EffectiveGrant
    {
        $working = $this->participantContext($account, $context);
        $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $account) : null;

        return $this->creationGrant($account, $working, $root, $plan, $review);
    }

    private function creationGrant(CanonicalIdentifier $account, RoleOwner $working, ?ProtectedRoleIdentity $root, CreationPlan $plan, bool $review): EffectiveGrant
    {
        $parent = $plan->parent === null ? null : $this->scopes->resolve($plan->parent);
        if (($parent !== null && $parent->type !== 'organization')
            || ! $plan->permitsCreator($working->type, $working->id)) {
            $this->reject();
        }
        if ($plan->reuseAccount !== null && (SecurityAccounts::lock($plan->reuseAccount)->state !== 'Active'
            || $this->scopes->accountContext($plan->reuseAccount)->id->value !== $parent?->id->value)) {
            $this->reject();
        }
        if (DB::table('business_entities')->where('id', $plan->business->value)->exists()
            && ! $this->scopes->available($working, new RoleOwner($plan->kind->value, $plan->business))) {
            $this->reject();
        }
        $jurisdiction = $parent ?? $working;
        if ($plan->selectedProvider !== null) {
            $jurisdiction = $this->scopes->resolve($plan->selectedProvider);
            if ($jurisdiction->type !== 'provider') {
                $this->reject();
            }
        }
        $permission = $this->permission($review ? CreationPlan::REVIEWS[$plan->kind->value] : $plan->operation(), $working, $working, $root, null);

        $allowDelegation = ! $review && ! $plan->localManagement;
        if ($jurisdiction->id != $working->id) {
            $this->assertPositive($account, $working, $working, $permission, $root, allowDelegation: $allowDelegation);
        }

        return $this->assertPositive($account, $working, $jurisdiction, $permission, $root, allowDelegation: $allowDelegation);
    }

    /** Validate exact first provisioning inside the creation transaction, before commit. */
    public function provisioning(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CreationPlan $plan,
        CanonicalIdentifier $account,
    ): ?ProtectedRoleIdentity {
        $authority = $this->creationAuthority($actor, $session, $secret, $plan);
        $draft = $this->records->business($plan->business, $account);
        if ($draft->kind !== $plan->kind || $draft->parent?->value !== $plan->parent?->value
            || $draft->version !== 1 || $draft->state->value !== 'Draft'
            || ($plan->reuseAccount !== null && $plan->reuseAccount->value !== $account->value)
            || SecurityAccounts::lock($account)->state !== ($plan->reuseAccount === null ? 'Pending Verification' : 'Active')) {
            $this->reject();
        }

        return $authority->protected;
    }

    /**
     * Exact bounded administrative selection. No session of any other account can match a supplied ID.
     * Qualified history, fresh operation proof and outcome writers are independent owning prerequisites.
     *
     * @param  list<CanonicalIdentifier>  $selection
     */
    public function sessionRecords(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $account,
        array $selection,
    ): ?ProtectedRoleIdentity {
        if ($selection === [] || (! in_array($operation, ['sessions.view_other', 'sessions.revoke_other', 'sessions.bulk_revoke', 'security_history.view_other'], true)
            && SessionAdministrationOperation::fromReviewPermission($operation) === null)
            || $actor->account->value === $account->value) {
            $this->reject();
        }
        $ids = array_map(static fn (CanonicalIdentifier $id): string => $id->value, $selection);
        if (count($ids) !== count(array_unique($ids))) {
            $this->reject();
        }

        $root = $this->accountAuthority($actor, $session, $secret, $operation, $account, 'session');
        $target = $this->scopes->accountContext($account);
        $records = DB::table('normal_sessions as session')->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->whereIn('session.id', $ids)->where('identity.user_id', $account->value)->where('identity.business_id', $target->id->value)
            ->where('identity.context_kind', $target->type === 'organization' ? 'customer' : $target->type)
            ->orderBy('session.id')->sharedLock()->get(['session.id']);
        if ($records->count() !== count($ids)) {
            $this->reject();
        }

        [$working] = $this->actor($actor, $session, $secret);
        $permission = $this->permission($operation, $target, $working, $root, 'session');
        foreach ($selection as $record) {
            $this->assertPositive($actor->account, $working, $target, $permission, $root, record: $record, recordAccount: $account,
                allowDelegation: SessionAdministrationOperation::fromReviewPermission($operation) === null);
        }

        return $root;
    }

    /**
     * Current candidate authority without manufacturing an authenticated session. This is not a decision or execution grant.
     * The owning reviewer binding independently checks the request, stage, segregation and sufficient protected projection.
     *
     * @param  list<CanonicalIdentifier>  $selection
     */
    public function sessionReviewerCandidate(
        CanonicalIdentifier $candidate,
        RoleOwner $context,
        SessionAdministrationOperation $operation,
        CanonicalIdentifier $account,
        array $selection,
    ): bool {
        return $this->sessionAdministrationCandidate($candidate, $context, $operation, $account, $selection, true);
    }

    /**
     * Current positive execution authority for the original requester of an Approval Request.
     * This offline check issues no Session, proof, Approval, Clearance or mutation authority.
     *
     * @param  list<CanonicalIdentifier>  $selection
     */
    public function sessionExecutionCandidate(
        CanonicalIdentifier $candidate,
        RoleOwner $context,
        SessionAdministrationOperation $operation,
        CanonicalIdentifier $account,
        array $selection,
    ): bool {
        return $this->sessionAdministrationCandidate($candidate, $context, $operation, $account, $selection, false);
    }

    /** @param list<CanonicalIdentifier> $selection */
    private function sessionAdministrationCandidate(CanonicalIdentifier $candidate, RoleOwner $context,
        SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $selection, bool $review): bool
    {
        $this->requireTransaction();
        SecurityAccounts::lockMany($candidate, $account);
        try {
            $operation->conditionFacts(count($selection));
            if ($selection === [] || $candidate->value === $account->value
                || SecurityAccounts::lock($candidate)->state !== 'Active' || SecurityAccounts::isProtected($account->value)) {
                return false;
            }
            $working = $this->scopes->resolve($context->id);
            $home = $this->scopes->accountContext($candidate);
            if ($working->type !== $context->type || ($home->id->value !== $working->id->value
                && (! $this->scopes->isDirectChild($home, $working) || ! $this->scopes->associated($candidate, $working)))) {
                return false;
            }
            $target = $this->scopes->accountContext($account);
            $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $candidate) : null;
            if ($root === null && $working->id->value !== $target->id->value) {
                return false;
            }
            $key = $review ? $operation->reviewPermission() : $operation->value;
            $this->accountGrant($candidate, $working, $target, $root, $key, $account, 'session');
            $ids = array_map(static fn (CanonicalIdentifier $id): string => $id->value, $selection);
            if (count($ids) !== count(array_unique($ids))) {
                return false;
            }
            $records = DB::table('normal_sessions as session')
                ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
                ->whereIn('session.id', $ids)->where('identity.user_id', $account->value)
                ->where('identity.business_id', $target->id->value)
                ->where('identity.context_kind', $target->type === 'organization' ? 'customer' : $target->type)
                ->orderBy('session.id')->sharedLock()->get(['session.id']);
            if ($records->count() !== count($ids)) {
                return false;
            }
            $permission = $this->permission($key, $target, $working, $root, 'session');
            foreach ($selection as $record) {
                $this->assertPositive($candidate, $working, $target, $permission, $root,
                    record: $record, recordAccount: $account, allowDelegation: ! $review);
            }

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Match one administrative delegation against the entire management request.
     * Independent operation and management authority can still authorize the ordinary path.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function roleChange(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        RoleOwner $owner,
        array $before,
        array $after,
    ): ?string {
        if (str_starts_with($operation, 'clearances.') || str_starts_with($operation, 'classifications.')) {
            $this->reject();
        }
        [$working, $root] = $this->actor($actor, $session, $secret);

        return $this->roleAuthority($actor->account, $working, $root, $operation, $owner, $before, $after);
    }

    /** Resolve offline authority only for the exact Role or Template context.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function roleCandidate(CanonicalIdentifier $account, RoleOwner $context, RoleOwner $owner,
        string $operation, array $before, array $after, bool $review): ?string
    {
        $this->requireTransaction();
        $working = $this->scopes->resolve($context->id);
        $home = $this->scopes->accountContext($account);
        $target = $this->scopes->resolve($owner->id);
        if ($working->type !== $context->type || $target->type !== $owner->type
            || ! in_array($operation, FoundationAuthorization::ROLE_OPERATIONS, true) || SecurityAccounts::lock($account)->state !== 'Active'
            || ($home->id->value !== $working->id->value
                && (! $this->scopes->isDirectChild($home, $working) || ! $this->scopes->associated($account, $working)))) {
            $this->reject();
        }
        $root = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $account) : null;
        if ($review) {
            $permission = $this->permission(FoundationAuthorization::roleReviewPermission($operation), $target, $working, $root, null);
            $this->assertPositive($account, $working, $target, $permission, $root, allowDelegation: false);

            return null;
        }

        return $this->roleAuthority($account, $working, $root, $operation, $owner, $before, $after);
    }

    /** @param list<string> $before
     * @param  list<string>  $after
     */
    private function roleAuthority(CanonicalIdentifier $account, RoleOwner $working, ?ProtectedRoleIdentity $root,
        string $operation, RoleOwner $owner, array $before, array $after): ?string
    {
        $target = $this->scopes->resolve($owner->id);
        $permission = $this->permission($operation, $target, $working, $root, null);
        if ($root !== null) {
            $this->currentCeiling($account, $working, $root, $target, array_values(array_diff($after, $before)));

            return null;
        }
        if ($owner->type !== $target->type || ! $this->independent->inScope($account, $working, $target)
            || $this->restrictions->blocks($account, $working, $target, $permission)) {
            $this->reject();
        }
        $added = array_values(array_diff($after, $before));
        if ($this->independent->source($account, $working, $permission) !== null) {
            try {
                $this->currentCeiling($account, $working, $root, $target, $added);

                return null;
            } catch (InvalidArgumentException) {
                // A distinct delegation must cover the whole operation on its own.
            }
        }
        $managed = array_values(array_unique([...$before, ...$after]));
        $this->catalogue->validateSelection($added, $target->type, requireUnfrozen: true);
        foreach ($managed as $key) {
            if ($this->restrictions->blocks($account, $working, $target, CanonicalIdentifier::fromString($key))) {
                $this->reject();
            }
        }
        $sources = $managed === [] ? [] : $this->delegations->effective($account, $working, $target, $permission, $managed);

        return $sources[0] ?? $this->reject();
    }

    /**
     * An owning grant writer must independently authorize the grant operation, affected recipients,
     * lockout and approval. This check fences each Permission to the actor's distinct management ceiling.
     *
     * @param  list<string>  $permissionIds
     */
    public function grantCeiling(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $target,
        array $permissionIds,
    ): void {
        [$working, $root] = $this->actor($actor, $session, $secret);
        $business = $this->scopes->resolve($target);
        $this->currentCeiling($actor->account, $working, $root, $business, $permissionIds);
    }

    /** @param list<string> $permissionIds */
    private function currentCeiling(CanonicalIdentifier $account, RoleOwner $working, ?ProtectedRoleIdentity $root,
        RoleOwner $business, array $permissionIds): void
    {
        foreach ($this->catalogue->validateSelection($permissionIds, $business->type, requireUnfrozen: true) as $id) {
            $key = DB::table('authorization_permissions')->where('id', $id)->value('operation_key');
            if (! is_string($key) || $this->operations->get($key, $this->contextKind($business))->authoritySource !== 'central-evaluator') {
                $this->reject();
            }
            $this->assertPositive($account, $working, $business, CanonicalIdentifier::fromString($id), $root, 'manage');
        }
    }

    private function accountAuthority(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $account,
        ?string $family,
    ): ?ProtectedRoleIdentity {
        // Lock both ends before resolving current bindings or enumerating affected scope.
        $this->requireTransaction();
        SecurityAccounts::lockMany($actor->account, $account);
        [$working, $root] = $this->actor($actor, $session, $secret);
        $target = $this->scopes->accountContext($account);
        if ($operation === 'accounts.recover') {
            $this->assertRecoveryJurisdiction($actor->account, $working, $target, $account);
        } elseif (($root === null && $working->id->value !== $target->id->value)
            || ($operation !== 'sessions.view_other' && SecurityAccounts::isProtected($account->value))) {
            $this->reject();
        }

        return $this->accountGrant($actor->account, $working, $target, $root, $operation, $account, $family)->protected;
    }

    private function accountGrant(
        CanonicalIdentifier $actor,
        RoleOwner $working,
        RoleOwner $target,
        ?ProtectedRoleIdentity $root,
        string $operation,
        CanonicalIdentifier $account,
        ?string $family,
    ): EffectiveGrant {
        $permission = $this->permission($operation, $target, $working, $root, $family);
        $allowDelegation = $operation !== 'accounts.review_recovery' && SessionAdministrationOperation::fromReviewPermission($operation) === null;
        $grant = $this->assertPositive($actor, $working, $target, $permission, $root, allowDelegation: $allowDelegation);
        if ($root === null && $target->type === 'organization') {
            if ($working->type !== 'main' && $this->scopes->initialOrganizationScope($account, $target)
                && ! $this->scopes->initialOrganizationScope($actor, $working)) {
                $this->reject();
            }
            foreach ($this->scopes->affectedUnits($account, $target) as $unit) {
                $affected = $this->scopes->resolve(CanonicalIdentifier::fromString($unit));
                $affectedGrant = $this->assertPositive($actor, $working, $affected, $permission, null, allowDelegation: $allowDelegation);
                if (($grant->source === 'delegated' || $affectedGrant->source === 'delegated') && $grant->id !== $affectedGrant->id) {
                    $this->reject();
                }
            }
        }

        return $grant;
    }

    private function assertRecoveryJurisdiction(
        CanonicalIdentifier $actor,
        RoleOwner $working,
        RoleOwner $target,
        CanonicalIdentifier $account,
    ): void {
        if ($actor->value === $account->value || SecurityAccounts::isProtected($account->value)
            || ! AccountState::from(SecurityAccounts::lock($account)->state)->allowsAdministrativeRecovery()) {
            $this->reject();
        }
        if ($working->type === 'main') {
            return;
        }
        if ($working->id->value !== $target->id->value
            || DB::table('administrative_designations')->where('business_id', $target->id->value)
                ->where('account_id', $account->value)->exists()) {
            $this->reject();
        }
    }

    /** @return array{RoleOwner, ?ProtectedRoleIdentity} */
    private function actor(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret, string $purpose = 'operate'): array
    {
        $this->requireTransaction();
        if ($actor->actor->value !== $actor->account->value || $actor->purpose !== $purpose) {
            $this->reject();
        }
        $this->sessions->assertCurrent($actor->account, $session, $secret);
        $home = $this->scopes->accountContext($actor->account);
        $working = $this->scopes->resolve($actor->context);
        if ($actor->kind !== $this->contextKind($working)
            || ($working->id->value !== $home->id->value
                && (! $this->scopes->isDirectChild($home, $working) || ! $this->scopes->associated($actor->account, $working)))) {
            $this->reject();
        }

        return [$working, $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $actor->account) : null];
    }

    private function permission(string $key, RoleOwner $target, RoleOwner $working, ?ProtectedRoleIdentity $root, ?string $family): CanonicalIdentifier
    {
        $operation = $this->operations->get($key, $this->contextKind($target));
        if ($root === null) {
            $this->operations->get($key, $this->contextKind($working));
        }
        if ($operation->authoritySource !== 'central-evaluator' || $operation->recordFamily !== $family || $operation->requiredSettings !== []) {
            $this->reject();
        }

        return $this->catalogue->availableOperation($key, $target->type);
    }

    private function assertPositive(
        CanonicalIdentifier $account,
        RoleOwner $working,
        RoleOwner $target,
        CanonicalIdentifier $permission,
        ?ProtectedRoleIdentity $root,
        string $capability = 'use',
        ?CanonicalIdentifier $record = null,
        ?CanonicalIdentifier $recordAccount = null,
        bool $allowDelegation = true,
    ): EffectiveGrant {
        if ($root !== null) {
            return new EffectiveGrant('protected', $root->assignment->value, $root);
        }
        if (! $this->independent->inScope($account, $working, $target)
            || $this->restrictions->blocks($account, $working, $target, $permission, $record, $recordAccount)) {
            $this->reject();
        }
        $independent = $this->independent->source($account, $working, $permission, $capability);
        if ($independent !== null) {
            return new EffectiveGrant('independent', $independent);
        }
        if ($capability === 'use' && $allowDelegation) {
            $delegated = $this->delegations->effective($account, $working, $target, $permission,
                record: $record, recordAccount: $recordAccount);
            if ($delegated !== []) {
                return new EffectiveGrant('delegated', $delegated[0]);
            }
        }

        $this->reject();
    }

    private function contextKind(RoleOwner $owner): string
    {
        return in_array($owner->type, ['distributor', 'shop'], true) ? 'unit' : $owner->type;
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            $this->reject();
        }
    }

    private function reject(): never
    {
        throw new InvalidArgumentException('Authorization unavailable.');
    }
}
