<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Security\SecurityAccounts;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Validates the exact initial definition within atomic provisioning. No Role or runtime authority is created. */
final class InitialRoleSelection
{
    public function __construct(
        private readonly StructuralRecordValidator $records,
        private readonly RoleTemplates $templates,
        private readonly AuthorizationCatalogue $catalogue,
    ) {}

    /**
     * @return array{owner: RoleOwner, account: CanonicalIdentifier, template: TemplateSelection, permissions: list<string>, scope: string, requires_parent_authority: bool}
     */
    public function forCreation(TrustedContext $actor, CreationPlan $plan, CanonicalIdentifier $account, TemplateSelection $template): array
    {
        SecurityAccounts::lockMany($actor->account, $account);
        $target = $this->records->business($plan->business, $account);
        if ($actor->purpose !== 'provisioning' || $target->kind !== $plan->kind || $target->parent?->value !== $plan->parent?->value
            || $target->state->value !== 'Draft' || $target->version !== 1
            || ($plan->reuseAccount !== null && $plan->reuseAccount->value !== $account->value)
            || ! $this->creatorMatches($actor, $plan)) {
            throw new InvalidArgumentException('Initial Role target or creator context is ineligible.');
        }
        $accountState = DB::table('user_masters')->where('id', $account->value)->value('state');
        if ($accountState !== ($plan->reuseAccount === null ? 'Pending Verification' : 'Active')) {
            throw new InvalidArgumentException('Initial Role account is ineligible.');
        }
        $kind = $plan->kind->value;
        if (! DB::table('authorization_initial_profiles')->where('entity_kind', $kind)->where('template_id', $template->id->value)->exists()) {
            throw new InvalidArgumentException('The exact initial administrative profile is required.');
        }
        $owner = new RoleOwner($kind, $plan->business);
        $profile = FoundationAuthorization::profile($kind);
        $permissions = $this->catalogue->validateSelection($this->templates->forRole($owner, $template), $kind);
        $approved = $this->catalogue->permissionIds($profile['permissions']);
        sort($approved);
        if ($permissions !== $approved) {
            throw new InvalidArgumentException('Initial profile exceeds or omits its approved administrative capabilities.');
        }

        return ['owner' => $owner, 'account' => $account, 'template' => $template, 'permissions' => $permissions,
            'scope' => $profile['scope'], 'requires_parent_authority' => $profile['requires_parent_authority']];
    }

    private function creatorMatches(TrustedContext $actor, CreationPlan $plan): bool
    {
        if (DB::table('user_masters')->where('id', $actor->account->value)->value('state') !== 'Active') {
            return false;
        }

        return match ($actor->kind) {
            'main' => DB::table('main_account_bindings')->where('user_id', $actor->account->value)
                ->where('portal_id', $actor->context->value)->exists(),
            'provider' => $plan->kind->value === 'organization'
                && DB::table('provider_account_bindings')->where('user_id', $actor->account->value)->where('provider_id', $actor->context->value)->exists()
                && DB::table('service_provider_relationships')->where('organization_id', $plan->business->value)
                    ->where('provider_kind', 'sub')->where('sub_portal_id', $actor->context->value)->lockForUpdate()->first() !== null,
            'organization' => $plan->kind->isUnit() && $plan->parent?->value === $actor->context->value
                && DB::table('customer_account_bindings')->where('user_id', $actor->account->value)
                    ->where('organization_id', $actor->context->value)->exists(),
            default => false,
        };
    }
}
