<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Authorization\EntityRoles;
use App\Application\Configuration\ConfigurationInitialization;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-registered composition contract; no live prerequisites adapter or provisioning endpoint exists. */
final class AtomicCreationContract
{
    public function __construct(
        private readonly DomainTransactionBoundary $boundary,
        private readonly StructuralRecordValidator $records,
        private readonly CreationPrerequisites $prerequisites,
        private readonly ?EntityRoles $roles = null,
    ) {}

    /**
     * All callbacks write on the same connection. External proof delivery occurs only after a verified commit.
     * A missing actual owning-package prerequisite throws and rolls the whole internal operation back.
     *
     * @param  callable(string): CanonicalIdentifier  $identityWrite
     * @param  callable(CanonicalIdentifier, string): CanonicalIdentifier  $accountWrite
     */
    public function assemble(
        CreationPlan $plan,
        TrustedContext $actor,
        string $operation,
        string $key,
        string $fingerprint,
        callable $identityWrite,
        callable $accountWrite,
        bool $controlledRetry = false,
    ): CanonicalIdentifier {
        if ($operation !== $plan->operation() || $actor->purpose !== 'provisioning'
            || $actor->actor->value !== $actor->account->value
            || ! $plan->permitsCreator($actor->kind, $actor->context)) {
            throw new InvalidArgumentException('Invalid provisioning context.');
        }
        $binding = $plan->binding($actor);
        $outcome = $this->boundary->provision('business-identity', $operation, $actor->context->value,
            $key, $fingerprint, $actor->account->value,
            function () use ($actor, $plan): bool {
                $this->prerequisites->assertCurrentCreator($actor, $plan);
                if (DB::table('business_entities')->where('id', $plan->business->value)->exists()) {
                    throw new InvalidArgumentException('Creation target already exists.');
                }

                return true;
            },
            function (string $attempt) use ($actor, $plan, $identityWrite, $accountWrite): ExecutionOutcome {
                $business = $identityWrite($attempt);
                if ($business->value !== $plan->business->value) {
                    throw new InvalidArgumentException('Missing exact created identity.');
                }
                $this->assertProvider($actor, $plan);
                $capacity = $this->prerequisites->assertCommercialBeforeAccount($plan, $business, $attempt);
                $reserved = $plan->profile === null ? null : $this->allocations($attempt, 'reserved');
                if ($reserved !== null) {
                    ($capacity ?? throw new InvalidArgumentException('Missing capacity owner.'))->assertReserved($actor, $plan, $reserved);
                }
                $account = $accountWrite($business, $attempt);
                if ($plan->reuseAccount !== null && $account->value !== $plan->reuseAccount->value) {
                    throw new InvalidArgumentException('Invalid initial account or reuse.');
                }
                $snapshot = $this->records->business($business, $account);
                if ($snapshot->kind !== $plan->kind ||
                    $snapshot->parent?->value !== $plan->parent?->value ||
                    $snapshot->state->value !== 'Draft' || $snapshot->version !== 1) {
                    throw new InvalidArgumentException('Created structural records do not match the plan.');
                }
                $facts = [];
                if ($plan->profile !== null) {
                    $roles = $this->roles ?? throw new InvalidArgumentException('Missing initial Role participant.');
                    $facts = $roles->establishInitial($actor, $plan, $account, $attempt);
                }
                $this->prerequisites->assertCompleteAuthorityAndCapacity($plan, $business, $account, $attempt);
                if ($plan->profile !== null && $plan->reuseAccount === null) {
                    $setup = app(ConfigurationInitialization::class);
                    if ($plan->parent === null) {
                        $setup->assertDraftSetup($business);
                    } else {
                        $setup->resolveOrdinarySetup($plan->parent);
                    }
                }
                $this->records->assertCurrent($snapshot);
                if ($reserved !== null && $reserved !== $this->allocations($attempt, 'consumed')) {
                    throw new InvalidArgumentException('Creation allocations changed.');
                }
                if ($reserved === null && DB::table('capacity_allocations')->where('attempt_id', $attempt)->where('state', '<>', 'consumed')->exists()) {
                    throw new InvalidArgumentException('Creation capacity is not committed.');
                }

                return new ExecutionOutcome($business->value, $facts);
            }, $binding, function () use ($actor, $plan): void {
                $this->assertReplay($actor, $plan);
            }, $controlledRetry);
        if ($outcome !== $plan->business->value) {
            throw new InvalidArgumentException('Provisioning outcome mismatch.');
        }

        return CanonicalIdentifier::fromString($outcome);
    }

    /**
     * The commercial owner selects applicable pools. Authenticated creation must
     * convert that same nonempty set, including for a unit reusing an account.
     *
     * @return list<array<string,mixed>>
     */
    private function allocations(string $attempt, string $state): array
    {
        $allocations = [];
        foreach (DB::table('capacity_allocations')->where('attempt_id', $attempt)->orderBy('id')->lockForUpdate()
            ->get(['id', 'pool_key', 'subject_key', 'expires_at', 'state', DB::raw('expires_at > clock_timestamp() as valid')]) as $row) {
            if ($row->state !== $state || $row->valid !== true) {
                throw new InvalidArgumentException('Creation capacity unavailable.');
            }
            $allocations[] = ['id' => $row->id, 'pool' => $row->pool_key, 'subject' => $row->subject_key, 'expiry' => $row->expires_at];
        }
        if ($allocations === []) {
            throw new InvalidArgumentException('Missing creation capacity.');
        }

        return $allocations;
    }

    /** Provider actors are bound by their context. Main selects either direct or an exact Sub-Portal. */
    private function assertProvider(TrustedContext $actor, CreationPlan $plan): void
    {
        if ($plan->profile === null || $plan->kind !== BusinessKind::Organization) {
            return;
        }
        $provider = $actor->kind === 'provider' ? $actor->context : $plan->selectedProvider;
        if (DB::table('service_provider_relationships')->where('organization_id', $plan->business->value)
            ->where('provider_kind', $provider === null ? 'main' : 'sub')->where('sub_portal_id', $provider?->value)
            ->where('version', 1)->whereRaw('effective_at <= clock_timestamp()')->sharedLock()->first(['organization_id']) === null) {
            throw new InvalidArgumentException('Initial Provider relationship unavailable.');
        }
    }

    public function assertReplay(TrustedContext $actor, CreationPlan $plan): void
    {
        $this->prerequisites->assertCurrentCreator($actor, $plan);
        $this->assertProvider($actor, $plan);
        $target = DB::table('business_entities')->where('id', $plan->business->value)
            ->where('kind', $plan->kind->value)->where('parent_organization_id', $plan->parent?->value)
            ->sharedLock()->first(['id']);
        if ($target === null) {
            throw new InvalidArgumentException('Provisioning outcome unavailable.');
        }
    }
}
