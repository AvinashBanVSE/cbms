<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Track exact scope loss independently of current scope regrant. */
final class ClearanceScopeRestoration
{
    public static function allows(string $grant, int $version, string $account, string $context, string $target,
        string $createdAt): bool
    {
        foreach (self::reviewsForLoss($account, $context, $target, $createdAt) as $review) {
            if (! DB::table($review['table'])->where('grant_id', $grant)
                ->where('grant_version', $version)->where($review['evidence'])->sharedLock()->exists()) {
                return false;
            }
        }

        return true;
    }

    public function review(RoleOwner $owner, CanonicalIdentifier $grant, int $version, CanonicalIdentifier $account,
        RoleOwner $context, CanonicalIdentifier $reviewer, string $reason, DataProtectionChangeAuthority $authority,
        ?CanonicalIdentifier $affectedUnit = null): void
    {
        DB::transaction(function () use ($owner, $grant, $version, $account, $context, $reviewer, $reason, $authority, $affectedUnit): void {
            SecurityChangeFence::acquire();
            /** @var object{subject_kind: string, subject_id: string, created_at: string, target_key: string, resource_key: string}|null $source */
            $source = DB::table('sensitive_clearance_grants')->where('id', $grant->value)->where('version', $version)
                ->where('governing_id', $owner->id->value)->where('business_id', $owner->id->value)->where('governing_type', $owner->type)
                ->where('state', 'Active')->where('starts_at', '<=', now())
                ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->lockForUpdate()->first(['subject_kind', 'subject_id', 'created_at', 'target_key', 'resource_key']);
            $scopes = new AuthorityScope;
            if ($source === null || trim($reason) === '' || $reviewer->value === $account->value
                || $scopes->accountContext($account)->id->value !== $context->id->value
                || ! $scopes->available($context, $owner) || ! $scopes->assigned($account, $context, $owner)
                || ! DB::table('user_masters')->where('id', $account->value)->where('state', 'Active')->sharedLock()->exists()) {
                throw new InvalidArgumentException('Clearance scope review requires current Account and target Scope.');
            }
            $scopeTarget = $owner;
            if ($affectedUnit !== null) {
                $targetAccount = match ($source->resource_key) {
                    'normal_sessions' => ClearanceTarget::sessionAccount($owner, $source->target_key),
                    'session_security_history' => ClearanceTarget::sessionHistory($owner, $source->target_key),
                    default => throw new InvalidArgumentException('Clearance scope review target is unavailable.'),
                };
                $scopeTarget = $scopes->resolve($affectedUnit);
                if (! in_array($affectedUnit->value, $scopes->affectedUnits($targetAccount, $owner), true)
                    || ! $scopes->assigned($account, $context, $scopeTarget)) {
                    throw new InvalidArgumentException('Clearance scope review requires an affected current unit.');
                }
            }
            $affected = $source->subject_kind === 'user' ? $source->subject_id === $account->value
                : DB::table('authorization_role_assignments as assignment')->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
                    ->where('role.id', $source->subject_id)->where('role.state', 'Active')->where('role.owner_id', $owner->id->value)
                    ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')->sharedLock()->exists();
            $reviews = self::reviewsForLoss($account->value, $context->id->value, $scopeTarget->id->value, $source->created_at);
            if (! $affected || $reviews === []) {
                throw new InvalidArgumentException('Clearance scope review has no affected source.');
            }

            $authority->authorize(new DataProtectionChange('clearances.review', $owner, $grant, [], [$grant->value],
                [$account->value], $reviewer, $reason, $affectedUnit));
            foreach ($reviews as $review) {
                DB::table($review['table'])->insertOrIgnore([
                    'grant_id' => $grant->value, 'grant_version' => $version, ...$review['evidence'],
                    'reviewer_id' => $reviewer->value, 'reason' => $reason, 'reviewed_at' => now(),
                ]);
            }
        }, 3);
    }

    /** @return list<array{table: string, evidence: array<string, int|string>}> */
    private static function reviewsForLoss(string $account, string $context, string $target, string $createdAt): array
    {
        /** @var object{scope_id: string, recorded_at: string}|null $loss */
        $loss = DB::table('clearance_scope_losses as loss')
            ->join('authorization_scope_mappings as scope', 'scope.id', '=', 'loss.scope_id')
            ->where('scope.account_id', $account)->where('scope.context_id', $context)->where('loss.target_id', $target)
            ->where('loss.recorded_at', '>=', $createdAt)
            ->orderByDesc('loss.recorded_at')->orderByDesc('loss.scope_id')->sharedLock()->first(['loss.scope_id', 'loss.recorded_at']);
        /** @var object{association_id: string, version: int, recorded_at: string}|null $association */
        $association = DB::table('user_business_association_history as history')
            ->join('user_business_associations as association', 'association.id', '=', 'history.association_id')
            ->join('business_entities as unit', 'unit.id', '=', 'association.unit_id')
            ->where('association.user_id', $account)->where('association.unit_id', $target)
            ->where('unit.parent_organization_id', $context)
            ->whereIn('history.action', ['suspend', 'revoke'])->where('history.scope_review_required', true)
            ->where('history.recorded_at', '>=', $createdAt)->orderByDesc('history.version')->orderByDesc('history.recorded_at')
            ->sharedLock()->first(['history.association_id', 'history.version', 'history.recorded_at']);

        $reviews = [];
        if ($loss !== null) {
            $reviews[] = ['table' => 'clearance_scope_restoration_reviews', 'evidence' => ['scope_loss_id' => $loss->scope_id]];
        }
        if ($association !== null) {
            $reviews[] = ['table' => 'clearance_association_restoration_reviews',
                'evidence' => ['association_id' => $association->association_id, 'association_version' => $association->version]];
        }

        return $reviews;
    }
}
