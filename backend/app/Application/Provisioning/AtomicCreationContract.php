<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\TrustedContext;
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
    ): CanonicalIdentifier {
        if ($operation === '' || $actor->purpose !== 'provisioning') {
            throw new InvalidArgumentException('Invalid provisioning context.');
        }
        $binding = hash('sha256', json_encode([$actor->actor->value, $actor->account->value,
            $actor->kind, $actor->purpose, $actor->context->value,
            $plan->business->value, $plan->kind->value, $plan->parent?->value, $plan->reuseAccount?->value], JSON_THROW_ON_ERROR));
        $outcome = $this->boundary->provision('business-identity', $operation, $actor->context->value,
            $key, $fingerprint, $actor->account->value,
            function () use ($actor, $plan): bool {
                $this->prerequisites->assertCurrentCreator($actor, $plan);
                if (DB::table('business_entities')->where('id', $plan->business->value)->exists()) {
                    throw new InvalidArgumentException('Creation target already exists.');
                }

                return true;
            },
            function (string $attempt) use ($plan, $identityWrite, $accountWrite): string {
                $business = $identityWrite($attempt);
                if ($business->value !== $plan->business->value) {
                    throw new InvalidArgumentException('Missing exact created identity.');
                }
                $this->prerequisites->assertCommercialBeforeAccount($plan, $business, $attempt);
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
                $this->prerequisites->assertCompleteAuthorityAndCapacity($plan, $business, $account, $attempt);

                return $business->value;
            }, $binding);

        return CanonicalIdentifier::fromString($outcome);
    }
}
