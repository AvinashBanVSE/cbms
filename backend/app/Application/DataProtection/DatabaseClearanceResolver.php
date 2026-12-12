<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\EffectiveClearance;
use App\Shared\DataGovernance\EffectiveClearanceResolver;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Reads only current, complete exact grants and active Role assignments inside the owning transaction. */
final class DatabaseClearanceResolver
{
    public function __construct(private readonly EffectiveClearanceResolver $resolver = new EffectiveClearanceResolver) {}

    public function resolve(ClearanceContext $context, string $account, DateTimeImmutable $at): EffectiveClearance
    {
        if (DB::transactionLevel() < 1 || ! $context->eligible) {
            return new EffectiveClearance(false, false);
        }

        // A grant is usable only while its principal and exact governing business
        // boundary remain current. Do not infer eligibility from the caller's
        // context flag: the account and business records are authoritative.
        $businessKind = DB::table('business_entities')->where('id', $context->business)
            ->sharedLock()->value('kind');
        if (! is_string($businessKind)
            || ! DB::table('user_masters')->where('id', $account)->where('state', 'Active')->sharedLock()->exists()) {
            return new EffectiveClearance(false, false);
        }

        /** @var list<object{role_id: string, role_version: int, assignment_id: string}> $assignments */
        $assignments = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account)->whereNull('assignment.ended_at')
            ->where('role.owner_id', $context->business)->where('role.owner_kind', $businessKind)->where('role.state', 'Active')
            ->orderBy('role.id')->sharedLock()->get([
                'role.id as role_id', 'role.version as role_version', 'assignment.id as assignment_id',
            ])->all();
        $roles = array_values(array_unique(array_map(static fn (object $assignment): string => $assignment->role_id, $assignments)));
        /** @var list<object{id: string, version: int, subject_kind: string, subject_id: string, business_id: string,
         * resource_key: string, operation_key: string, field_key: string, target_key: string, state: string,
         * starts_at: string, ends_at: string|null}> $rows
         */
        $rows = DB::table('sensitive_clearance_grants')->where('business_id', $context->business)
            ->where('resource_key', $context->resource)->where('operation_key', $context->operation)
            ->where('field_key', $context->field)->where('target_key', $context->target)
            ->where('state', 'Active')->where('starts_at', '<=', $at)
            ->where(function (Builder $query) use ($at): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })->where(function (Builder $query) use ($roles, $account): void {
                $query->where(fn (Builder $subject) => $subject->where('subject_kind', 'user')->where('subject_id', $account));
                if ($roles !== []) {
                    $query->orWhere(fn (Builder $subject) => $subject->where('subject_kind', 'role')->whereIn('subject_id', $roles));
                }
            })->orderBy('id')->sharedLock()->get();
        $grants = [];
        foreach ($rows as $row) {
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
                $row->business_id, $row->resource_key, $row->operation_key, $row->field_key, $row->target_key,
                $row->state, new DateTimeImmutable($row->starts_at), $row->ends_at === null ? null : new DateTimeImmutable($row->ends_at));
        }

        try {
            return $this->resolver->resolve($context, $at, $account, $roles, $grants);
        } catch (InvalidArgumentException) {
            return new EffectiveClearance(false, false);
        }
    }
}
