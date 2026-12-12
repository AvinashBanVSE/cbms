<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Track exact scope loss independently of current scope regrant. */
final class ClearanceScopeRestoration
{
    public static function allows(string $grant, int $version, string $account, string $context, string $target,
        string $createdAt): bool
    {
        $loss = self::latestLoss($account, $context, $target, $createdAt);

        return $loss === null || DB::table('clearance_scope_restoration_reviews')->where('grant_id', $grant)
            ->where('grant_version', $version)->where('scope_loss_id', $loss)->sharedLock()->exists();
    }

    public function review(RoleOwner $owner, CanonicalIdentifier $grant, int $version, CanonicalIdentifier $account,
        RoleOwner $context, CanonicalIdentifier $reviewer, string $reason, DataProtectionChangeAuthority $authority): void
    {
        DB::transaction(function () use ($owner, $grant, $version, $account, $context, $reviewer, $reason, $authority): void {
            AdministrativeLockout::serializeChange();
            /** @var object{subject_kind: string, subject_id: string, created_at: string}|null $source */
            $source = DB::table('sensitive_clearance_grants')->where('id', $grant->value)->where('version', $version)
                ->where('governing_id', $owner->id->value)->where('business_id', $owner->id->value)->where('governing_type', $owner->type)
                ->where('state', 'Active')->where('starts_at', '<=', now())
                ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->lockForUpdate()->first(['subject_kind', 'subject_id', 'created_at']);
            $scopes = new AuthorityScope;
            if ($source === null || trim($reason) === '' || $reviewer->value === $account->value
                || $scopes->accountContext($account)->id->value !== $context->id->value
                || ! $scopes->available($context, $owner) || ! $scopes->assigned($account, $context, $owner)
                || ! DB::table('user_masters')->where('id', $account->value)->where('state', 'Active')->sharedLock()->exists()) {
                throw new InvalidArgumentException('Clearance scope review requires current Account and target Scope.');
            }
            $affected = $source->subject_kind === 'user' ? $source->subject_id === $account->value
                : DB::table('authorization_role_assignments as assignment')->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
                    ->where('role.id', $source->subject_id)->where('role.state', 'Active')->where('role.owner_id', $owner->id->value)
                    ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')->sharedLock()->exists();
            $loss = self::latestLoss($account->value, $context->id->value, $owner->id->value, $source->created_at);
            if (! $affected || $loss === null) {
                throw new InvalidArgumentException('Clearance scope review has no affected source.');
            }

            $authority->authorize(new DataProtectionChange('clearances.review', $owner, $grant, [], [$grant->value],
                [$account->value], $reviewer, $reason));
            DB::table('clearance_scope_restoration_reviews')->insertOrIgnore([
                'grant_id' => $grant->value, 'grant_version' => $version, 'scope_loss_id' => $loss,
                'reviewer_id' => $reviewer->value, 'reason' => $reason, 'reviewed_at' => now(),
            ]);
        }, 3);
    }

    private static function latestLoss(string $account, string $context, string $target, string $createdAt): ?string
    {
        $loss = DB::table('clearance_scope_losses as loss')
            ->join('authorization_scope_mappings as scope', 'scope.id', '=', 'loss.scope_id')
            ->where('scope.account_id', $account)->where('scope.context_id', $context)->where('loss.target_id', $target)
            ->where('loss.recorded_at', '>=', $createdAt)
            ->orderByDesc('loss.recorded_at')->orderByDesc('loss.scope_id')->sharedLock()->value('loss.scope_id');

        return is_string($loss) ? $loss : null;
    }
}
