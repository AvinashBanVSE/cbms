<?php

declare(strict_types=1);

namespace App\Application\AccountIdentity;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\DataProtection\ClearanceDependencyLifecycle;
use App\Application\Security\SecurityAccounts;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Shared persistence for an independently authorized account transition. */
final class AccountStateWriter
{
    public function write(CanonicalIdentifier $account, AccountState $before, AccountState $after, int $version, string $actor, string $reason): int
    {
        $reason = trim($reason);
        if (DB::transactionLevel() < 1 || ! $before->mayTransitionTo($after)
            || $reason === '' || mb_strlen($reason) > 500 || $actor === '' || mb_strlen($actor) > 150) {
            throw new InvalidArgumentException('Account transition unavailable.');
        }
        if ($after === AccountState::Terminated) {
            AdministrativeLockout::serializeChange();
        }
        $subject = SecurityAccounts::lock($account);
        if ($subject->state !== $before->value || $subject->version !== $version) {
            throw new InvalidArgumentException('Account transition unavailable.');
        }
        if ($after === AccountState::Terminated && (SecurityAccounts::isProtected($account->value)
            || DB::table('administrative_designations')->where('account_id', $account->value)->exists())) {
            throw new InvalidArgumentException('Account transition unavailable.');
        }

        $operation = CanonicalIdentifier::generate()->value;
        $at = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $account->value, 'prior_state' => $before->value,
            'next_state' => $after->value, 'version' => $version + 1, 'actor_reference' => $actor,
            'reason' => $reason, 'effective_at' => $at, 'recorded_at' => $at,
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => $after->value, 'version' => $version + 1, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => $actor, 'lifecycle_reason' => $reason, 'lifecycle_at' => $at,
        ]);

        if ($after === AccountState::Terminated) {
            ClearanceDependencyLifecycle::accountTerminated($account, $version + 1, $operation);
        }

        return $version + 1;
    }
}
