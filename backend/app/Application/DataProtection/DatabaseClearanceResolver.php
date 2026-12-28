<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\ClearanceSelector;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\EffectiveClearance;
use App\Shared\DataGovernance\EffectiveClearanceResolver;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Reads only current, complete exact grants and active Role assignments inside the owning transaction. */
final class DatabaseClearanceResolver
{
    public function __construct(private readonly EffectiveClearanceResolver $resolver = new EffectiveClearanceResolver,
        private readonly ?DataElementRegistry $elements = null) {}

    public function resolve(ClearanceContext $context, string $account, DateTimeImmutable $at): EffectiveClearance
    {
        if (DB::transactionLevel() < 1 || ! $context->eligible) {
            return new EffectiveClearance(false, false);
        }
        // Share the policy/association writer fence before reading eligibility and loss
        // evidence, so a successful read is ordered before or after the complete change.
        DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");

        // A grant is usable only while its principal and exact governing business
        // boundary remain current. Do not infer eligibility from the caller's
        // context flag: the account and business records are authoritative.
        try {
            $scopes = new AuthorityScope;
            $business = $scopes->resolve(CanonicalIdentifier::fromString($context->business));
            $registry = $this->elements ?? FoundationDataElements::registry();
            $element = $registry->get($context->resource, $context->field);
            $targetAccount = null;
            if ($context->resource === 'normal_sessions') {
                $targetAccount = ClearanceTarget::sessionAccount($business, $context->target);
            } elseif ($context->resource === 'session_security_history') {
                $targetAccount = ClearanceTarget::sessionHistory($business, $context->target);
            } elseif (in_array($context->resource, ['session_setting_revisions', 'security_setting_revisions'], true)) {
                ClearanceTarget::configurationScope($business, $context->target);
            } else {
                throw new InvalidArgumentException('Clearance resource is unavailable.');
            }
            $scopeTargets = [$context->business];
            if ($targetAccount !== null && $business->type === 'organization') {
                array_push($scopeTargets, ...$scopes->affectedUnits($targetAccount, $business));
            }
        } catch (InvalidArgumentException) {
            return new EffectiveClearance(false, false);
        }
        if (! DB::table('user_masters')->where('id', $account)->where('state', 'Active')->sharedLock()->exists()) {
            return new EffectiveClearance(false, false);
        }
        if ($element->nonDisclosable) {
            return new EffectiveClearance(true, false);
        }

        /** @var list<object{role_id: string, role_version: int, assignment_id: string}> $assignments */
        $assignments = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account)->whereNull('assignment.ended_at')
            ->where('role.owner_id', $context->business)->where('role.owner_kind', $business->type)->where('role.state', 'Active')
            ->orderBy('role.id')->sharedLock()->get([
                'role.id as role_id', 'role.version as role_version', 'assignment.id as assignment_id',
            ])->all();
        $roles = array_values(array_unique(array_map(static fn (object $assignment): string => $assignment->role_id, $assignments)));
        $timestamp = $at->format('Y-m-d\TH:i:s.uP');
        /** @var list<object{id: string, version: int, subject_kind: string, subject_id: string, business_id: string,
         * resource_key: string, operation_key: string, field_key: string, target_key: string, state: string,
         * starts_at: string, ends_at: string|null, created_at: string}> $rows
         */
        $rows = DB::table('sensitive_clearance_grants')->where('business_id', $context->business)
            ->where('resource_key', $context->resource)->where('operation_key', $context->operation)
            ->where('target_key', $context->target)
            ->where('state', 'Active')->where('starts_at', '<=', $timestamp)
            ->where(function (Builder $query) use ($timestamp): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $timestamp);
            })->where(function (Builder $query) use ($roles, $account): void {
                $query->where(fn (Builder $subject) => $subject->where('subject_kind', 'user')->where('subject_id', $account));
                if ($roles !== []) {
                    $query->orWhere(fn (Builder $subject) => $subject->where('subject_kind', 'role')->whereIn('subject_id', $roles));
                }
            })->orderBy('id')->sharedLock()->get();
        $grants = [];
        foreach ($rows as $row) {
            $history = DB::table('sensitive_clearance_history')->where('grant_id', $row->id)
                ->where('version', $row->version)->value('snapshot');
            if (! is_string($history)) {
                continue;
            }
            $snapshot = json_decode($history, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($snapshot)) {
                continue;
            }
            $matches = match ($snapshot['selector'] ?? null) {
                null => $row->field_key === $context->field,
                ClearanceSelector::Selected->value => is_array($snapshot['selector_elements'] ?? null)
                    && in_array($element->identity, $snapshot['selector_elements'], true)
                    && (count($snapshot['selector_elements']) === 1 || in_array($context->operation, $element->clearanceOperations, true)),
                ClearanceSelector::CurrentEligibleSnapshot->value => is_array($snapshot['selector_elements'] ?? null)
                    && in_array($element->identity, $snapshot['selector_elements'], true)
                    && in_array($context->operation, $element->clearanceOperations, true),
                ClearanceSelector::ExplicitDynamicEligible->value => in_array($context->operation, $element->clearanceOperations, true),
                default => false,
            };
            if (! $matches || ! ClearanceAccountRestoration::allows($row->id, $row->version, $account, $row->created_at)
                || ($targetAccount !== null && $targetAccount->value !== $account
                    && ! ClearanceAccountRestoration::allows($row->id, $row->version, $targetAccount->value, $row->created_at))) {
                continue;
            }
            foreach ($scopeTargets as $scopeTarget) {
                if (! ClearanceScopeRestoration::allows($row->id, $row->version, $account,
                    $context->workingContext ?? $context->business, $scopeTarget, $row->created_at)) {
                    continue 2;
                }
            }
            if ($row->subject_kind === 'role') {
                $reviewed = false;
                foreach ($assignments as $assignment) {
                    if ($assignment->role_id !== $row->subject_id) {
                        continue;
                    }
                    if (DB::table('sensitive_clearance_role_reviews')->where('grant_id', $row->id)
                        ->where('role_id', $row->subject_id)->where('assignment_id', $assignment->assignment_id)
                        ->where('role_version', $assignment->role_version)->where('grant_version', $row->version)->exists()) {
                        $reviewed = true;
                        break;
                    }
                }
                if (! $reviewed) {
                    continue;
                }
            }
            $grants[] = new SensitiveClearanceGrant($row->id, $row->subject_kind, $row->subject_id,
                $row->business_id, $row->resource_key, $row->operation_key, $context->field, $row->target_key,
                $row->state, new DateTimeImmutable($row->starts_at), $row->ends_at === null ? null : new DateTimeImmutable($row->ends_at));
        }

        try {
            return $this->resolver->resolve($context, $at, $account, $roles, $grants);
        } catch (InvalidArgumentException) {
            return new EffectiveClearance(false, false);
        }
    }
}
