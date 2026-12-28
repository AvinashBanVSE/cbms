<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Application\Configuration\SecurityPolicyOperation;
use App\Application\Configuration\SessionPolicyOperation;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolve exact Session or configuration targets before accepting a Clearance boundary. */
final class ClearanceTarget
{
    public static function validateBoundary(RoleOwner $owner, ClearanceBoundary $boundary, DataElementRegistry $elements,
        bool $requireActive = true): void
    {
        if ($boundary->business !== $owner->id->value || ! in_array($boundary->resource,
            ['normal_sessions', 'session_security_history', 'session_setting_revisions', 'security_setting_revisions'], true)) {
            throw new InvalidArgumentException('Clearance boundary has no qualified resource and governing target.');
        }
        foreach ($boundary->operations as $operation) {
            $writer = str_replace('.review_', '.', $operation);
            $validConfigurationOperation = match ($boundary->resource) {
                'session_setting_revisions' => SessionPolicyOperation::tryFrom($writer) !== null
                    && $writer !== SessionPolicyOperation::View->value,
                'security_setting_revisions' => SecurityPolicyOperation::tryFrom($writer) !== null
                    && $writer !== SecurityPolicyOperation::View->value,
                'session_security_history' => $writer === 'security_history.view_other',
                default => false,
            };
            if (! in_array($boundary->resource, ['normal_sessions', 'session_security_history'], true)
                && ! $validConfigurationOperation) {
                throw new InvalidArgumentException('Clearance operation is outside the exact configuration writer contract.');
            }
            if (array_diff($boundary->elements, $elements->clearanceSelection($boundary->resource, $operation)) !== []) {
                throw new InvalidArgumentException('Clearance boundary includes a field outside the qualified operation.');
            }
        }
        foreach ($boundary->targets as $target) {
            if ($boundary->resource === 'normal_sessions') {
                self::sessionAccount($owner, $target, $requireActive);
            } elseif ($boundary->resource === 'session_security_history') {
                self::sessionHistory($owner, $target, $requireActive);
            } else {
                self::configurationScope($owner, $target, $requireActive);
            }
        }
    }

    public static function configurationScope(RoleOwner $owner, string $target, bool $requireActive = true): void
    {
        $id = CanonicalIdentifier::fromString($target);
        if ($id->value !== $owner->id->value) {
            throw new InvalidArgumentException('Clearance configuration target is outside its governing scope.');
        }
        if ($owner->type === 'main') {
            if ((new AuthorityScope)->resolve($id)->type !== 'main') {
                throw new InvalidArgumentException('Clearance configuration target is unavailable.');
            }

            return;
        }
        $query = DB::table('business_entities')->where('id', $id->value)->where('kind', $owner->type);
        if ($requireActive) {
            $query->where('state', 'Active');
        }
        if (! $query->sharedLock()->exists()) {
            throw new InvalidArgumentException('Clearance configuration target is unavailable.');
        }
    }

    public static function sessionAccount(RoleOwner $owner, string $target, bool $requireActive = true): CanonicalIdentifier
    {
        $id = CanonicalIdentifier::fromString($target);
        $account = DB::table('normal_sessions as session')
            ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->where('session.id', $id->value)->where('identity.business_id', $owner->id->value)
            ->sharedLock()->value('identity.user_id');
        $subject = is_string($account) ? CanonicalIdentifier::fromString($account) : $id;
        if (! DB::table('user_masters')->where('id', $subject->value)
            ->when($requireActive, fn (Builder $query) => $query->where('state', 'Active'))->sharedLock()->exists()
            || (new AuthorityScope)->accountContext($subject)->id->value !== $owner->id->value) {
            throw new InvalidArgumentException('Authorization unavailable.');
        }

        return $subject;
    }

    public static function sessionHistory(RoleOwner $owner, string $target, bool $requireActive = true): CanonicalIdentifier
    {
        $id = CanonicalIdentifier::fromString($target);
        $account = DB::table('session_security_history as history')
            ->join('normal_sessions as session', 'session.id', '=', 'history.session_id')
            ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->where('history.id', $id->value)->where('identity.business_id', $owner->id->value)
            ->whereColumn('history.account_id', 'identity.user_id')
            ->sharedLock()->value('history.account_id');
        if (! is_string($account)
            || ! DB::table('user_masters')->where('id', $account)
                ->when($requireActive, fn (Builder $query) => $query->where('state', 'Active'))->sharedLock()->exists()
            || (new AuthorityScope)->accountContext(CanonicalIdentifier::fromString($account))->id->value !== $owner->id->value) {
            throw new InvalidArgumentException('Authorization unavailable.');
        }

        return CanonicalIdentifier::fromString($account);
    }
}
