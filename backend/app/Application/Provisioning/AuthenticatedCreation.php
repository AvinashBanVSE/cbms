<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalService;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

/**
 * Authenticated internal composition for creation. The domain participants own commercial, route,
 * capacity and initial authority evidence. No serving adapter can supply missing participant facts.
 */
final readonly class AuthenticatedCreation
{
    public function __construct(
        private CentralAuthorization $authorization,
        private SessionLedger $sessions,
        private AtomicCreationContract $creation,
        private ApprovalService $approvals,
    ) {}

    /**
     * The identity and account writers are internal, same-connection participants.
     *
     * @param  callable(string): CanonicalIdentifier  $identityWrite
     * @param  callable(CanonicalIdentifier, string): CanonicalIdentifier  $accountWrite
     */
    public function assemble(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationPlan $plan, string $key, string $fingerprint,
        callable $identityWrite, callable $accountWrite): CanonicalIdentifier
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $plan, $key, $fingerprint, $identityWrite, $accountWrite): CanonicalIdentifier|Throwable|null {
            SecurityChangeFence::acquire();
            if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
                throw new InvalidArgumentException('Invalid creation fingerprint.');
            }
            $grant = $this->authorization->creationAuthority($actor, $session, $secret, $plan);
            if (! $this->sessions->verifyOwningFactors($actor->account, $session, $secret, $proof)) {
                return null;
            }
            // Keep the challenge outside the savepoint for all participant writes and replay checks.
            try {
                return DB::transaction(function () use ($actor, $session, $secret, $plan, $key, $fingerprint, $identityWrite, $accountWrite, $grant): CanonicalIdentifier {
                    $this->assertDirect($actor, $plan, $grant->protected !== null);
                    $binding = hash('sha256', json_encode([$plan->operation(), $session->value, $fingerprint,
                        $plan->business->value, $plan->parent?->value, $plan->reuseAccount?->value], JSON_THROW_ON_ERROR));

                    return $this->creation->assemble($plan, $actor, $plan->operation(), $key, $binding, $identityWrite,
                        function (CanonicalIdentifier $business, string $attempt) use ($actor, $session, $secret, $plan, $accountWrite): CanonicalIdentifier {
                            $account = $accountWrite($business, $attempt);
                            $root = $this->authorization->provisioning($actor, $session, $secret, $plan, $account);
                            $this->assertDirect($actor, $plan, $root !== null);

                            return $account;
                        });
                });
            } catch (Throwable $failure) {
                return $failure;
            }
        }, 3);
        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result ?? throw new InvalidArgumentException('Provisioning proof unavailable.');
    }

    /** A required review without an approved provisioning participant cannot become a direct grant. */
    private function assertDirect(TrustedContext $actor, CreationPlan $plan, bool $protected): void
    {
        ApprovalPolicyStore::lockApplicability($actor->kind, $actor->context->value, $plan->operation());
        $this->approvals->assertEffectsAvailable([hash('sha256', 'business-identity:'.$plan->business->value)]);
        if ($protected) {
            return;
        }
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $actor->account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $actor->kind)->where('role.owner_id', $actor->context->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();
        $context = ApprovalResolutionContext::fromVerifiedFacts($actor->account->value, $actor->kind, $actor->context->value,
            $plan->operation(), $plan->business->value, $roles, $plan->reuseAccount === null ? [] : [$plan->reuseAccount->value],
            ['reuse_account' => $plan->reuseAccount !== null], false, $actor->context->value);
        $parameters = ['reuse_account' => new ApprovalConditionParameter(ApprovalConditionType::BOOLEAN,
            [ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS])];
        if ((new ApprovalPolicyResolver)->resolve($context, (new ApprovalPolicyStore)->currentForContext($context), $parameters)->required) {
            throw new InvalidArgumentException('Provisioning requires independent approval.');
        }
    }
}
