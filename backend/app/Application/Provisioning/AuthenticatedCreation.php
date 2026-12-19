<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\AccountIdentity\InitialAccount;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\UncertainExecution;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\AttemptReconciler;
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
     */
    public function assemble(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof, CreationPlan $plan, string $key, string $fingerprint,
        callable $identityWrite, InitialAccount $accountWrite, bool $controlledRetry = false): CanonicalIdentifier
    {
        $result = DB::transaction(function () use ($actor, $session, $secret, $proof, $plan, $key, $fingerprint, $identityWrite, $accountWrite, $controlledRetry): CanonicalIdentifier|Throwable|null {
            SecurityChangeFence::acquire();
            $intent = new CreationIntent($plan, $fingerprint);
            $grant = $this->authorization->creationAuthority($actor, $session, $secret, $plan);
            if (! $this->sessions->verifyOwningFactors($actor->account, $session, $secret, $proof)) {
                return null;
            }
            $binding = hash('sha256', json_encode([$plan->operation(), $session->value, $fingerprint,
                $plan->business->value, $plan->parent?->value, $plan->reuseAccount?->value], JSON_THROW_ON_ERROR));

            $reconciler = new AttemptReconciler;
            $requestBinding = $plan->binding($actor);

            // Keep the challenge outside the savepoint for all participant writes and replay checks.
            try {
                return DB::transaction(function () use ($actor, $session, $secret, $plan, $key, $binding, $identityWrite, $accountWrite, $grant, $intent,
                    $reconciler, $requestBinding, $controlledRetry): CanonicalIdentifier {
                    if ($controlledRetry) {
                        $reconciler->authorizeAtomicRetry('business-identity', $plan->operation(), $actor->context->value, $key,
                            $binding, $requestBinding, static fn (): bool => DB::table('business_entities')->where('id', $plan->business->value)->exists()
                                || DB::table('capacity_allocations')->where('subject_key', $plan->business->value)
                                    ->where('state', '<>', 'released')->exists());
                    }
                    $this->assertDirect($actor, $intent, $grant->protected !== null);
                    $accountWrite->assertMatches($plan);
                    $outcome = $this->creation->assemble($plan, $actor, $plan->operation(), $key, $binding, $identityWrite,
                        function (CanonicalIdentifier $business, string $attempt) use ($actor, $session, $secret, $plan, $accountWrite, $intent): CanonicalIdentifier {
                            $account = $accountWrite->write($actor, $plan, $attempt);
                            $root = $this->authorization->provisioning($actor, $session, $secret, $plan, $account);
                            $this->assertDirect($actor, $intent, $root !== null);

                            return $account;
                        }, $controlledRetry);
                    $current = $this->authorization->creationAuthority($actor, $session, $secret, $plan);
                    $this->assertDirect($actor, $intent, $current->protected !== null);

                    return $outcome;
                });
            } catch (UncertainExecution) {
                $attempt = $reconciler->fence('business-identity', $plan->operation(), $actor->context->value,
                    $key, $binding, $requestBinding, $intent->effects());
                if ($controlledRetry) {
                    $reconciler->retainAtomicRetryFence($attempt);
                }

                return new InvalidArgumentException('Provisioning outcome unresolved.');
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
    private function assertDirect(TrustedContext $actor, CreationIntent $intent, bool $protected): void
    {
        ApprovalPolicyStore::lockApplicability($actor->kind, $actor->context->value, $intent->operation);
        $this->approvals->assertEffectsAvailable($intent->effects());
        if ($protected) {
            return;
        }
        $context = $intent->context($actor->account, new RoleOwner($actor->kind, $actor->context), false);
        if ((new ApprovalPolicyResolver)->resolve($context, (new ApprovalPolicyStore)->currentForContext($context), $intent->parameters())->required) {
            throw new InvalidArgumentException('Provisioning requires independent approval.');
        }
    }
}
