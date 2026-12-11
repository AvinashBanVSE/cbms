<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Domain\BusinessIdentity\BusinessKind;
use App\Domain\BusinessIdentity\BusinessState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-serving exact persisted relationship checks inside the owning transaction. */
final class StructuralRecordValidator
{
    public function business(CanonicalIdentifier $business, CanonicalIdentifier $account): StructuralSnapshot
    {
        $this->requireTransaction();
        $row = DB::table('business_entities')->where('id', $business->value)->lockForUpdate()->first();
        $version = $row?->version;
        if ($row === null || ! is_string($row->kind) || ! is_string($row->state) ||
            (! is_int($version) && (! is_string($version) || ! ctype_digit($version)))) {
            throw new InvalidArgumentException('Incomplete structural record.');
        }
        $kind = BusinessKind::tryFrom($row->kind);
        $state = BusinessState::tryFrom($row->state);
        if ($kind === null || $state === null || (int) $version < 1 ||
            ! DB::table('credential_identities')->where('user_id', $account->value)->exists()) {
            throw new InvalidArgumentException('Incomplete structural record.');
        }
        if ($kind === BusinessKind::Provider) {
            $this->requireBindingAndDesignation('provider_account_bindings', 'provider_id', 'provider', $business, $account);
            if (! DB::table('business_professional_identities')->where('id', $row->professional_identity_id)
                ->whereNotNull('legal_identity_id')->exists()) {
                throw new InvalidArgumentException('Incomplete Provider identity.');
            }
        } elseif ($kind === BusinessKind::Organization) {
            $this->requireBindingAndDesignation('customer_account_bindings', 'organization_id', 'customer', $business, $account);
            if (! DB::table('tenant_contexts')->where('organization_id', $business->value)->exists() ||
                ! DB::table('service_provider_relationships')->where('organization_id', $business->value)->exists() ||
                ! DB::table('business_professional_identities')->where('id', $row->professional_identity_id)
                    ->whereNotNull('legal_identity_id')->exists()) {
                throw new InvalidArgumentException('Incomplete Organization identity.');
            }
        } else {
            if (! is_string($row->parent_organization_id) ||
                ! DB::table('business_entities')->where('id', $row->parent_organization_id)->where('kind', 'organization')->exists() ||
                ! DB::table('tenant_contexts')->where('organization_id', $row->parent_organization_id)->exists() ||
                ! DB::table('customer_account_bindings')->where('user_id', $account->value)
                    ->where('organization_id', $row->parent_organization_id)->exists() ||
                ! DB::table('user_business_associations')->where('user_id', $account->value)
                    ->where('unit_id', $business->value)->whereNull('ended_at')->whereNull('suspended_at')->exists()) {
                throw new InvalidArgumentException('Incomplete exact unit association.');
            }
        }

        return new StructuralSnapshot($business, $kind, $state, (int) $version, $account,
            is_string($row->parent_organization_id) ? CanonicalIdentifier::fromString($row->parent_organization_id) : null);
    }

    public function portal(CanonicalIdentifier $portal, CanonicalIdentifier $account): void
    {
        $this->requireTransaction();
        $row = DB::table('main_portal_identity')->where('id', $portal->value)->lockForUpdate()->first();
        if ($row === null || ! DB::table('main_portal_professional_identity')->where('portal_id', $portal->value)->exists() ||
            ! DB::table('ownership_links')->where('set_id', $row->ownership_set_id)->exists() ||
            ! DB::table('protected_root_identity')->where('portal_id', $portal->value)
                ->where('account_id', $account->value)->exists() ||
            ! DB::table('main_account_bindings')->where('portal_id', $portal->value)
                ->where('user_id', $account->value)->exists() ||
            ! DB::table('credential_identities')->where('user_id', $account->value)->exists()) {
            throw new InvalidArgumentException('Incomplete protected installation records.');
        }
    }

    public function assertCurrent(StructuralSnapshot $snapshot): void
    {
        $this->requireTransaction();
        $row = DB::table('business_entities')->where('id', $snapshot->business->value)->lockForUpdate()->first();
        $version = $row?->version;
        if ($row === null || $row->kind !== $snapshot->kind->value ||
            $row->parent_organization_id !== $snapshot->parent?->value ||
            $row->state !== $snapshot->state->value ||
            (! is_int($version) && (! is_string($version) || ! ctype_digit($version))) ||
            (int) $version !== $snapshot->version) {
            throw new InvalidArgumentException('Stale structural snapshot.');
        }
        $this->business($snapshot->business, $snapshot->account);
    }

    public function assertCausalTransition(StructuralSnapshot $prior, StructuralSnapshot $next, CanonicalIdentifier $operation): void
    {
        $this->requireTransaction();
        if ($prior->business->value !== $next->business->value || $prior->kind !== $next->kind ||
            $prior->parent?->value !== $next->parent?->value ||
            $prior->account->value !== $next->account->value || $prior->version + 1 !== $next->version ||
            ! $prior->state->permits($next->state) ||
            ! DB::table('business_lifecycle_history')->where('operation_id', $operation->value)
                ->where('business_id', $next->business->value)->where('version', $next->version)
                ->where('prior_state', $prior->state->value)->where('next_state', $next->state->value)->exists()) {
            throw new InvalidArgumentException('Invalid causal lifecycle snapshot.');
        }
        $this->assertCurrent($next);
    }

    private function requireBindingAndDesignation(string $table, string $column, string $context, CanonicalIdentifier $business, CanonicalIdentifier $account): void
    {
        if (! DB::table($table)->where('user_id', $account->value)->where($column, $business->value)->exists() ||
            ! DB::table('administrative_designations')->where('context_kind', $context)
                ->where('business_id', $business->value)->where('account_id', $account->value)->exists()) {
            throw new InvalidArgumentException('Incomplete exact designated account.');
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Structural validation requires the owning transaction.');
        }
    }
}
