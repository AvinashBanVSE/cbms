<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\GovernanceBinding;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Approval\UncertainExecution;
use App\Application\DataProtection\AuthenticatedDataProtectionChange;
use App\Application\DataProtection\ClearanceManagementCeilings;
use App\Application\DataProtection\DataProtectionChange;
use App\Application\DataProtection\DataProtectionChangeAuthority;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** One authenticated transaction. Never register this stateful binding as a container singleton. */
final class RoleApprovalOperation implements ApprovalOperationContract, DataProtectionChangeAuthority, ReviewerAuthorityBinding, RoleChangeAuthority
{
    use GovernanceBinding;

    private readonly RoleOwner $working;

    private readonly RoleTemplates $templates;

    private readonly int $transaction;

    private bool $writing = false;

    /** @var list<array{operation:string,record:string,delegation:?string}> */
    private array $changes = [];

    /** @var array<string,array{type:string,id:string,ceiling_id?:string}> */
    private array $clearanceSources = [];

    private string $bindingOperation;

    /** @var array<string,string> Pending coordinator attempts around the single owning mutation. */
    private array $activeNested = [];

    /** @var (Closure(string):string)|null Private same-transaction continuation, never caller-supplied. */
    private ?Closure $nestedWrite = null;

    public function identity(): string
    {
        return $this->bindingOperation;
    }

    /** Version 3 retains separate nested Clearance requests and their atomic execution bindings. */
    public function version(): int
    {
        return 3;
    }

    /** @param array<string,string> $nestedRequests */
    private function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly AuthorizationCatalogue $catalogue,
        private readonly AdministrativeLockout $lockout,
        private readonly RoleCommand $command,
        private readonly CanonicalIdentifier $requester,
        private readonly TrustedContext $actor,
        private readonly CanonicalIdentifier $session,
        #[SensitiveParameter] private readonly string $secret,
        private ?string $requestId,
        private readonly ExecutionTransaction $execution,
        ?string $nestedOperation = null,
        private readonly ?string $executionKey = null,
        private readonly array $nestedRequests = [],
    ) {
        SecurityChangeFence::assertHeld();
        $this->working = (new AuthorityScope)->resolve($actor->context);
        $this->transaction = $this->transactionId();
        $this->templates = new RoleTemplates($catalogue, $this);
        $operations = [...$command->nestedCreations(), ...array_column($command->clearanceChanges(), 'operation')];
        if (($nestedOperation !== null && ! in_array($nestedOperation, $operations, true))
            || array_diff(array_keys($nestedRequests), $operations) !== []) {
            throw new ApprovalSecureError;
        }
        foreach ($nestedRequests as $id) {
            try {
                CanonicalIdentifier::fromString($id);
            } catch (InvalidArgumentException) {
                throw new ApprovalSecureError;
            }
        }
        $this->bindingOperation = $nestedOperation ?? $command->operation;
    }

    /** A failed challenge returns through the owning transaction before the gateway denies.
     * @param  array<string,string>  $nestedRequests
     */
    public static function authenticate(CentralAuthorization $authorization, AuthorizationCatalogue $catalogue,
        AdministrativeLockout $lockout, RoleCommand $command, CanonicalIdentifier $requester,
        TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        ?string $requestId, SessionLedger $sessions, #[SensitiveParameter] SessionAdministrationProof $proof,
        ExecutionTransaction $execution, ?string $nestedOperation = null, ?string $executionKey = null,
        array $nestedRequests = []): ?self
    {
        SecurityChangeFence::assertHeld();
        $authorization->assertAuthenticated($actor, $session, $secret);
        if (! $sessions->verifyOwningFactors($actor->account, $session, $secret, $proof)) {
            return null;
        }

        return new self($authorization, $catalogue, $lockout, $command, $requester, $actor, $session,
            $secret, $requestId, $execution, $nestedOperation, $executionKey, $nestedRequests);
    }

    /** A nested request is consumable only by this exact owning execution key and operation. */
    public static function nestedKey(string $key, string $operation): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $key) !== 1
            || ! in_array($operation, ['clearances.expand', 'clearances.restore', 'roles.create', 'templates.create'], true)) {
            throw new ApprovalSecureError;
        }

        $domain = str_starts_with($operation, 'clearances.') ? 'role-clearance' : 'role-creation';

        return hash('sha256', json_encode([$domain, $key, $operation], JSON_THROW_ON_ERROR));
    }

    public function conditionParameters(): array
    {
        $count = new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [
            ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL,
        ]);

        return str_starts_with($this->identity(), 'clearances.') ? ['affected_accounts' => $count]
            : ['affected_accounts' => $count, 'permission_count' => $count];
    }

    private function bindingTarget(): string
    {
        return $this->command->target($this->identity());
    }

    private function resolve(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        [$before, $after] = $this->command->selections($this->catalogue, $this->templates, false);
        if (! $review) {
            foreach ($this->command->nestedCreations() as $creation) {
                $this->authorization->roleCandidate($account, $this->working, $this->command->owner, $creation, [], $after, false);
            }
        }
        if ($this->identity() === $this->command->operation) {
            $this->authorization->roleCandidate($account, $this->working, $this->command->owner, $this->identity(), $before, $after, $review);
        } else {
            $this->authorization->roleCandidate($this->requester, $this->working, $this->command->owner,
                $this->command->operation, $before, $after, false);
            if ($review && in_array($this->identity(), $this->command->nestedCreations(), true)) {
                $this->authorization->roleCandidate($account, $this->working, $this->command->owner, $this->identity(), [], $after, true);
            } elseif ($review) {
                $this->authorization->protectionCandidate($account, $this->working->id,
                    str_replace('.', '.review_', $this->identity()), $this->command->owner);
            }
        }
        $beneficiaries = $this->command->beneficiaries();
        if ($review && ($account->value === $this->requester->value || in_array($account->value, $beneficiaries, true))) {
            throw new ApprovalSecureError;
        }
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $this->working->type)->where('role.owner_id', $this->working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        $context = ApprovalResolutionContext::fromVerifiedFacts($account->value, $this->working->type, $this->working->id->value,
            $this->identity(), $this->bindingTarget(), $roles, $beneficiaries,
            str_starts_with($this->identity(), 'clearances.') ? ['affected_accounts' => count($beneficiaries)]
                : ['affected_accounts' => count($beneficiaries), 'permission_count' => count(array_unique([...$before, ...$after]))],
            $this->working->type === 'main' && ProtectedRoleIdentity::current($this->working->id, $account) !== null, $this->working->id->value);
        $this->clearanceSources = [];
        if ($review) {
            $this->resolve($this->requester, false);
        } else {
            foreach ($this->command->clearanceChanges() as $change) {
                $this->checkClearance($change, $context);
            }
        }

        return $context;
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
        $this->command->selections($this->catalogue, $this->templates, true);
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        if (! DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->where('status', 'pending')->exists()) {
            throw new ApprovalSecureError;
        }
        if ($this->identity() !== $this->command->operation) {
            $write = $this->nestedWrite ?? throw new ApprovalSecureError;
            $result = $write($attemptId);
        } else {
            $this->changes = [];
            $result = $this->executeNested(0, $this->nestedContexts($context));
        }

        return new ExecutionOutcome($result, ['role_changes' => $this->changes, 'clearance_authority' => $this->clearanceSources,
            'nested_approvals' => $this->nestedRequests,
            'owner' => $this->command->owner->id->value,
            'reason' => $this->command->reason, 'impact' => $context->facts, 'version' => $this->command->version,
            'command_hash' => hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))]);
    }

    /** @return list<ApprovalResolutionContext> */
    private function nestedContexts(ApprovalResolutionContext $context): array
    {
        $contexts = [];
        foreach ($this->command->nestedCreations() as $creation) {
            $contexts[] = ApprovalResolutionContext::fromVerifiedFacts($context->actorReference, $context->accountContext,
                $context->businessContext, $creation, $this->command->target($creation), $context->roleReferences,
                [], $context->facts, $context->protectedOwner, $context->governingEntity);
        }
        foreach ($this->command->clearanceChanges() as $change) {
            $contexts[] = $this->clearanceContext($change, $context);
        }

        return $contexts;
    }

    private function requiresNestedReview(ApprovalResolutionContext $context): bool
    {
        ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
        $parameters = $this->conditionParameters();
        if (str_starts_with($context->operation, 'clearances.')) {
            unset($parameters['permission_count']);
        }

        return ! $context->protectedOwner && (new ApprovalPolicyResolver)->resolve($context,
            (new ApprovalPolicyStore)->currentForContext($context), $parameters)->required;
    }

    /** Each configured request enters its own coordinator execution before the single Role writer runs.
     * @param  list<ApprovalResolutionContext>  $contexts
     */
    private function executeNested(int $index, array $contexts): string
    {
        if (! isset($contexts[$index])) {
            $this->writing = true;
            try {
                $result = $this->command->apply(new EntityRoles($this->catalogue, $this->templates, $this, $this->lockout, $this), $this->templates);
                $this->lockout->assertPreserved();

                return $result;
            } finally {
                $this->writing = false;
            }
        }
        $nestedContext = $contexts[$index];
        $operation = $nestedContext->operation;
        $id = $this->nestedRequests[$operation] ?? null;
        if (! $this->requiresNestedReview($nestedContext) && $id === null) {
            return $this->executeNested($index + 1, $contexts);
        }
        if ($id === null) {
            throw new ApprovalSecureError;
        }
        [$nested, $service] = $this->nestedBinding($operation, $id);
        $nested->nestedWrite = function (string $attempt) use ($index, $contexts, $operation): string {
            $this->activeNested[$operation] = $attempt;
            try {
                return $this->executeNested($index + 1, $contexts);
            } finally {
                unset($this->activeNested[$operation]);
            }
        };

        try {
            return $service->execute($id, $nested, $nestedContext);
        } catch (ApprovalSecureError $error) {
            if (DB::table('approval_requests')->where('id', $id)->where('execution_control', 'uncertain')->exists()) {
                // The owning coordinator must retain the shared effect fence after its savepoint rolls back.
                throw new UncertainExecution;
            }
            throw $error;
        }
    }

    /** @return array{self,ApprovalService} */
    private function nestedBinding(string $operation, string $id): array
    {
        $key = self::nestedKey($this->executionKey ?? throw new ApprovalSecureError, $operation);
        if (! DB::table('approval_requests')->where('id', $id)->where('request_key', $key)->where('operation', $operation)
            ->where('business_context', $this->working->id->value)->where('requester_reference', $this->requester->value)
            ->where('target_reference', $this->command->target($operation))
            ->whereRaw('frozen_payload = CAST(? AS jsonb)', [json_encode($this->command->payload(), JSON_THROW_ON_ERROR)])->exists()) {
            throw new ApprovalSecureError;
        }
        $nested = clone $this;
        $nested->bindingOperation = $operation;
        $nested->requestId = $id;
        $registry = new ApprovalOperationRegistry($this->authorization->operationRegistry());
        $registry->register($nested);

        return [$nested, new ApprovalService(new ApprovalPolicyResolver, $this->execution, new AttemptReconciler, $registry)];
    }

    /** The Role writer may request only the exact live expansion/restoration derived from this command. */
    public function authorize(DataProtectionChange $change): void
    {
        SecurityChangeFence::assertHeld();
        if (! $this->writing || ! in_array($change, $this->command->clearanceChanges())) {
            throw new ApprovalSecureError;
        }
        $context = $this->context(false);
        $this->checkClearance($change, $context);
        $nested = $this->clearanceContext($change, $context);
        if (! $nested->protectedOwner && (new ApprovalPolicyResolver)->resolve($nested,
            (new ApprovalPolicyStore)->currentForContext($nested), ['affected_accounts' => $this->conditionParameters()['affected_accounts']])->required
            && ! DB::table('execution_attempts')->where('id', $this->activeNested[$change->operation] ?? '')
                ->where('owner', 'Approval')->where('operation', $change->operation)->where('status', 'pending')
                ->where('context_key', $this->working->id->value)->exists()) {
            throw new ApprovalSecureError;
        }
    }

    private function checkClearance(DataProtectionChange $change, ApprovalResolutionContext $context): void
    {
        $this->clearanceSources[$change->operation] = AuthenticatedDataProtectionChange::candidate($this->authorization,
            new ClearanceManagementCeilings($this->authorization), FoundationDataElements::registry(),
            $this->requester, $this->working->id, $change);
        $nested = $this->clearanceContext($change, $context);
        ApprovalPolicyStore::lockApplicability($nested->accountContext, $nested->businessContext, $nested->operation);
    }

    private function clearanceContext(DataProtectionChange $change, ApprovalResolutionContext $context): ApprovalResolutionContext
    {
        return ApprovalResolutionContext::fromVerifiedFacts($this->requester->value, $context->accountContext,
            $context->businessContext, $change->operation, $change->record->value,
            $context->roleReferences, $change->affectedAccounts, ['affected_accounts' => count($change->affectedAccounts)],
            $this->working->type === 'main' && ProtectedRoleIdentity::current($this->working->id, $this->requester) !== null,
            $context->governingEntity);
    }

    /** Nested creation must independently satisfy its own Permission and applicable policy. */
    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void
    {
        SecurityChangeFence::assertHeld();
        if (! $this->writing || $owner != $this->command->owner) {
            throw new ApprovalSecureError;
        }
        $delegation = $this->authorization->roleChange($this->actor, $this->session, $this->secret, $operation, $owner, $before, $after);
        $context = $this->context(false);
        if ($operation !== $this->identity()) {
            [, $requested] = $this->command->selections($this->catalogue, $this->templates, true);
            if (! in_array($operation, $this->command->nestedCreations(), true)
                || $before !== [] || $requested !== $after || $affectedAccounts !== []) {
                throw new ApprovalSecureError;
            }
            foreach ($this->nestedContexts($context) as $nested) {
                if ($nested->operation === $operation && $this->requiresNestedReview($nested)
                    && ! DB::table('execution_attempts')->where('id', $this->activeNested[$operation] ?? '')
                        ->where('owner', 'Approval')->where('operation', $operation)->where('status', 'pending')
                        ->where('context_key', $this->working->id->value)->exists()) {
                    throw new ApprovalSecureError;
                }
            }
        } else {
            [$prior, $requested] = $this->command->selections($this->catalogue, $this->templates, true);
            if (($this->command->record !== null && $this->command->record->value !== $record->value)
                || $prior !== $before || $requested !== $after || $context->beneficiaryReferences !== $affectedAccounts) {
                throw new ApprovalSecureError;
            }
        }
        $this->changes[] = ['operation' => $operation, 'record' => $record->value, 'delegation' => $delegation];
    }

    private function hasHistory(string $result): bool
    {
        if (! $this->command->historyExists($result)) {
            return false;
        }
        if ($this->identity() === $this->command->operation) {
            $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $this->identity())
                ->where('context_key', $this->working->id->value)->where('request_key', $this->executionKey)->value('id');
            $commandHash = hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR));
            $audits = DB::table('mandatory_audit')->where('attempt_id', $attempt)->where('owner', 'Approval')
                ->where('event', $this->identity())->where('actor_key', $this->requester->value)
                ->where('facts->command_hash', $commandHash)->get(['facts']);
            if ($audits->isEmpty()) {
                return false;
            }
            foreach ($audits as $audit) {
                $decoded = is_string($audit->facts) ? json_decode($audit->facts, true) : null;
                $stored = is_array($decoded) ? ($decoded['nested_approvals'] ?? null) : null;
                if (! is_array($stored) || $stored != $this->nestedRequests) {
                    return false;
                }
            }
            $context = $this->context(false);
            foreach ($this->nestedContexts($context) as $nestedContext) {
                $id = $this->nestedRequests[$nestedContext->operation] ?? null;
                if ($id === null) {
                    if ($this->requiresNestedReview($nestedContext)) {
                        return false;
                    }

                    continue;
                }
                [$nested, $service] = $this->nestedBinding($nestedContext->operation, $id);
                if ($service->replayCompleted($id, $nested, $nestedContext) !== $result) {
                    return false;
                }
            }
        }

        return true;
    }
}
