<?php

declare(strict_types=1);

namespace App\Application\AccountIdentity;

use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Security\SecretVerifier;
use App\Application\Security\SecurityAccounts;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** First binding inside the pending business operation. No credential issuance or activation. */
final readonly class InitialAccount
{
    private ?string $email;

    public function __construct(#[SensitiveParameter] ?string $email = null)
    {
        if ($email !== null && (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new InvalidArgumentException('Initial account unavailable.');
        }
        $this->email = $email === null ? null : strtolower($email);
    }

    public function binding(CanonicalIdentifier $business): ?string
    {
        return $this->email === null ? null : (new SecretVerifier)->digest('initial-account:'.$business->value, $this->email);
    }

    public function assertMatches(CreationPlan $plan): void
    {
        if (($this->email === null) !== ($plan->reuseAccount !== null)
            || $plan->accountBinding !== $this->binding($plan->business)) {
            throw new InvalidArgumentException('Initial account unavailable.');
        }
    }

    public function write(TrustedContext $actor, CreationPlan $plan, string $attempt): CanonicalIdentifier
    {
        SecurityChangeFence::assertHeld();
        $this->assertMatches($plan);
        $business = $plan->business;
        if ($actor->purpose !== 'provisioning' || $actor->actor != $actor->account
            || ! $plan->permitsCreator($actor->kind, $actor->context) || $plan->profile === null
            || ! DB::table('execution_attempts')->where('id', $attempt)->where('owner', 'business-identity')
                ->where('context_key', $actor->context->value)->where('operation', $plan->operation())
                ->where('request_binding', $plan->binding($actor))->where('status', 'pending')->exists()
            || DB::table('business_entities')->where('id', $business->value)->where('kind', $plan->kind->value)
                ->where('parent_organization_id', $plan->parent?->value)->where('state', 'Draft')->where('version', 1)
                ->lockForUpdate()->first(['id']) === null) {
            throw new InvalidArgumentException('Initial account unavailable.');
        }
        $account = $plan->reuseAccount;
        if ($account === null) {
            $account = CanonicalIdentifier::generate();
            DB::table('user_masters')->insert(['id' => $account->value, 'email' => $this->email, 'created_at' => now(), 'updated_at' => now()]);
            $provider = $plan->kind === BusinessKind::Provider;
            $home = $plan->parent ?? $business;
            DB::table($provider ? 'provider_account_bindings' : 'customer_account_bindings')->insert([
                'user_id' => $account->value, ($provider ? 'provider_id' : 'organization_id') => $home->value, 'created_at' => now(),
            ]);
            DB::table('credential_identities')->insert(['user_id' => $account->value]);
            if (! $plan->kind->isUnit()) {
                DB::table('administrative_designations')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'context_kind' => $provider ? 'provider' : 'customer',
                    'business_id' => $business->value, 'account_id' => $account->value, 'created_at' => now(),
                ]);
            }
        } elseif (SecurityAccounts::lock($account)->state !== 'Active'
            || SecurityAccounts::binding($account->value) !== ['kind' => 'customer', 'business' => $plan->parent?->value]) {
            throw new InvalidArgumentException('Initial account unavailable.');
        }
        if ($plan->kind->isUnit()) {
            $association = CanonicalIdentifier::generate();
            DB::table('user_business_associations')->insert([
                'id' => $association->value, 'user_id' => $account->value, 'unit_id' => $business->value, 'created_at' => now(),
            ]);
            DB::table('user_business_association_history')->insert([
                'association_id' => $association->value, 'version' => 1, 'action' => 'establish',
                'actor_id' => $actor->account->value, 'actor_context_id' => $actor->context->value,
                'reason' => $plan->operation(), 'recorded_at' => DB::raw('clock_timestamp()'),
            ]);
        }

        return $account;
    }
}
