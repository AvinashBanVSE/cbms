<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityEvidence;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\ProtectedRoleIdentity;
use App\Application\Authorization\RoleOwner;
use App\Application\Configuration\SecurityPolicyOperation;
use App\Application\Configuration\SessionPolicyOperation;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationOperation;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\DataProtection;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** One backend field gate: current operation authority, current clearance and non-disclosable boundary. */
final class DataProtectionAccess
{
    public function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly DatabaseClearanceResolver $clearance,
        private readonly DatabaseEffectiveClassificationResolver $classification,
        private readonly DataElementRegistry $elements,
    ) {}

    /**
     * Internal administrative projection for SES.R010. Resolve the exact records before reading
     * fields and apply classification and clearance independently to each returned value.
     *
     * @param  list<CanonicalIdentifier>  $selection
     * @return list<array<string, string>>
     */
    public function sessionProjection(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, CanonicalIdentifier $account, array $selection): array
    {
        return DB::transaction(function () use ($actor, $session, $secret, $account, $selection): array {
            DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
            $operation = 'sessions.view_other';
            $protected = $this->authorization->sessionRecords($actor, $session, $secret, $operation, $account, $selection);
            $business = (new AuthorityScope)->accountContext($account);
            ClearanceTarget::sessionAccount($business, $account->value);
            $output = [];
            foreach ($selection as $record) {
                /** @var object{id: string, client: string, state: string}|null $row */
                $row = DB::table('normal_sessions')->where('id', $record->value)->sharedLock()->first(['id', 'client', 'state']);
                if ($row === null) {
                    throw new InvalidArgumentException('Authorization unavailable.');
                }
                $fields = [];
                foreach (['id', 'client', 'state'] as $field) {
                    if ($this->sessionFieldAllowed($actor->account, $actor->context, $business, $protected, $operation, $record, $field)) {
                        $fields[$field] = $row->{$field};
                    }
                }
                if (! isset($fields['id'])) {
                    throw new InvalidArgumentException('Authorization unavailable.');
                }
                $output[] = $fields;
            }

            return $output;
        }, 3);
    }

    /**
     * Independent write Clearance for the exact session mutation. The owning operation keeps the
     * transaction and applies the applicable fresh proof and execution safeguards before writing.
     *
     * @param  list<CanonicalIdentifier>  $selection
     */
    public function assertSessionWrite(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, string $operation, CanonicalIdentifier $account, array $selection): void
    {
        AuthorityEvidence::requireTransaction();
        if (! in_array($operation, ['sessions.revoke_other', 'sessions.bulk_revoke'], true)) {
            throw new InvalidArgumentException('Authorization unavailable.');
        }
        DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
        $protected = $this->authorization->sessionRecords($actor, $session, $secret, $operation, $account, $selection);
        $business = (new AuthorityScope)->accountContext($account);
        ClearanceTarget::sessionAccount($business, $account->value);
        foreach ($selection as $record) {
            if (! $this->sessionFieldAllowed($actor->account, $actor->context, $business, $protected, $operation, $record, 'state')) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
        }
    }

    /** @param list<CanonicalIdentifier> $selection */
    public function assertSessionCandidateClearance(CanonicalIdentifier $requester, RoleOwner $working,
        SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $selection): void
    {
        SecurityChangeFence::assertHeld();
        $business = (new AuthorityScope)->accountContext($account);
        ClearanceTarget::sessionAccount($business, $account->value);
        $protected = $working->type === 'main' ? ProtectedRoleIdentity::current($working->id, $requester) : null;
        foreach ($selection as $record) {
            if (! $this->sessionFieldAllowed($requester, $working->id, $business, $protected, $operation->value, $record, 'state')) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
        }
    }

    /**
     * Require current exact field Clearance for a policy mutation while retaining the writer's security fence.
     * The operation schema selects only the columns that its registered mutation can change.
     */
    public function assertConfigurationWrite(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, RoleOwner $target,
        SessionPolicyOperation|SecurityPolicyOperation $operation, EffectiveGrant $expectedGrant): void
    {
        AuthorityEvidence::requireTransaction();
        SecurityChangeFence::assertHeld();
        $currentGrant = $operation instanceof SessionPolicyOperation
            ? $this->authorization->sessionPolicy($actor, $session, $secret, $operation, $target)['grant']
            : $this->authorization->securityPolicy($actor, $session, $secret, $operation, $target)['grant'];
        if (! $this->sameGrant($currentGrant, $expectedGrant)) {
            throw new InvalidArgumentException('Authorization unavailable.');
        }
        $this->assertPolicyFields($actor->account, $actor->context, $target, $operation, $currentGrant, false);
    }

    /** Field admission for current candidates, including independent review Permissions. */
    public function assertPolicyFields(CanonicalIdentifier $account, CanonicalIdentifier $context, RoleOwner $target,
        SessionPolicyOperation|SecurityPolicyOperation $operation, EffectiveGrant $currentGrant, bool $review): void
    {
        SecurityChangeFence::assertHeld();
        $key = $review ? $operation->reviewPermission() : $operation->value;
        $resource = $operation instanceof SessionPolicyOperation
            ? 'session_setting_revisions' : 'security_setting_revisions';
        $fields = match ($operation) {
            SessionPolicyOperation::Configure, SessionPolicyOperation::RemoveOverride,
            SecurityPolicyOperation::Configure, SecurityPolicyOperation::RemoveOverride => ['setting_key', 'local_value'],
            SessionPolicyOperation::SetLockedMaximum => ['setting_key', 'locked_maximum'],
            SessionPolicyOperation::SetOverrideEligibility,
            SecurityPolicyOperation::SetOverrideEligibility => ['setting_key', 'override_eligible'],
            SessionPolicyOperation::Synchronize => ['setting_key', 'local_value', 'override_eligible', 'locked_maximum'],
            SecurityPolicyOperation::Synchronize => ['setting_key', 'local_value', 'override_eligible'],
            default => throw new InvalidArgumentException('Authorization unavailable.'),
        };
        $scope = (new AuthorityScope)->resolve($target->id);
        if ($scope->type !== $target->type || $scope->id->value !== $target->id->value) {
            throw new InvalidArgumentException('Authorization unavailable.');
        }
        ClearanceTarget::configurationScope($scope, $target->id->value, true);
        foreach ($fields as $field) {
            $element = $this->elements->get($resource, $field);
            if (! in_array($key, $element->clearanceOperations, true)) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
            $classification = $this->classification->resolve($target->id->value, $resource, $field);
            $cleared = $currentGrant->protected !== null || $classification === 'normal'
                || $this->clearance->resolve(new ClearanceContext($target->id->value, $resource, $key,
                    $field, $target->id->value, true, $context->value), $account->value,
                    new DateTimeImmutable)->sensitive;
            if (! DataProtection::canDiscloseElement($element, $classification, true, $cleared)) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
        }
    }

    /**
     * Internal candidate review projection. The owning binding separately authenticates actual decisions and
     * verifies request/stage/segregation. No partial rows, hidden-target counts, credentials or host details are returned.
     *
     * @param  list<CanonicalIdentifier>  $selection
     * @return list<array{id: string, state: string, generation: int}>
     */
    public function sessionReviewProjection(CanonicalIdentifier $reviewer, RoleOwner $context,
        SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $selection): array
    {
        AuthorityEvidence::requireTransaction();
        if (! $this->authorization->sessionReviewerCandidate($reviewer, $context, $operation, $account, $selection)) {
            throw new InvalidArgumentException('Review projection unavailable.');
        }
        $business = (new AuthorityScope)->accountContext($account);
        ClearanceTarget::sessionAccount($business, $account->value);
        $protected = $context->type === 'main' ? ProtectedRoleIdentity::current($context->id, $reviewer) : null;
        $output = [];
        foreach ($selection as $record) {
            foreach (['id', 'state', 'generation'] as $field) {
                if (! $this->sessionFieldAllowed($reviewer, $context->id, $business, $protected,
                    $operation->reviewPermission(), $record, $field)) {
                    throw new InvalidArgumentException('Review projection unavailable.');
                }
            }
            /** @var object{id: string, state: string, generation: int|string}|null $row */
            $row = DB::table('normal_sessions')->where('id', $record->value)->sharedLock()->first(['id', 'state', 'generation']);
            if ($row === null) {
                throw new InvalidArgumentException('Review projection unavailable.');
            }
            $output[] = ['id' => $row->id, 'state' => $row->state, 'generation' => (int) $row->generation];
        }

        return $output;
    }

    private function sessionFieldAllowed(CanonicalIdentifier $account, CanonicalIdentifier $context, RoleOwner $business, ?ProtectedRoleIdentity $protected,
        string $operation, CanonicalIdentifier $record, string $field): bool
    {
        $element = $this->elements->get('normal_sessions', $field);
        $classification = $this->classification->resolve($business->id->value, 'normal_sessions', $field, $record->value);
        $clearance = $protected !== null || $classification === 'normal'
            || $this->clearance->resolve(new ClearanceContext($business->id->value, 'normal_sessions',
                $operation, $field, $record->value, true, $context->value), $account->value, new DateTimeImmutable)->sensitive;

        return DataProtection::canDiscloseElement($element, $classification, true, $clearance);
    }

    private function sameGrant(EffectiveGrant $current, EffectiveGrant $expected): bool
    {
        $currentProtected = $current->protected;
        $expectedProtected = $expected->protected;

        return $current->source === $expected->source && $current->id === $expected->id
            && (($currentProtected === null && $expectedProtected === null)
                || ($currentProtected !== null && $expectedProtected !== null
                    && $currentProtected->portal->value === $expectedProtected->portal->value
                    && $currentProtected->account->value === $expectedProtected->account->value
                    && $currentProtected->role->value === $expectedProtected->role->value
                    && $currentProtected->assignment->value === $expectedProtected->assignment->value));
    }
}
