<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolve the exact supported target from its Account or Session owner before accepting a clearance boundary. */
final class ClearanceTarget
{
    public static function validateBoundary(RoleOwner $owner, ClearanceBoundary $boundary, DataElementRegistry $elements,
        bool $requireActive = true): void
    {
        if ($boundary->business !== $owner->id->value || $boundary->resource !== 'normal_sessions') {
            throw new InvalidArgumentException('Clearance boundary has no qualified resource and governing target.');
        }
        foreach ($boundary->operations as $operation) {
            if (array_diff($boundary->elements, $elements->clearanceSelection($boundary->resource, $operation)) !== []) {
                throw new InvalidArgumentException('Clearance boundary includes a field outside the qualified operation.');
            }
        }
        foreach ($boundary->targets as $target) {
            self::sessionAccount($owner, $target, $requireActive);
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
}
