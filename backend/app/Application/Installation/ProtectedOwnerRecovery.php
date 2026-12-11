<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\AccountIdentity\AccountStateWriter;
use App\Application\Authorization\AdministrativeLockout;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecurityAccounts;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-serving protected console operation for the existing installed owner only. */
final readonly class ProtectedOwnerRecovery
{
    public function __construct(
        private ProtectedRecoveryAccess $access,
        private RestrictedProofs $proofs,
        private ProtectedOwnerRecoveryEffects $effects,
        private AccountStateWriter $states = new AccountStateWriter,
    ) {}

    /** @return array{id: CanonicalIdentifier, secret: string} Restricted handover for use inside the authorized console. */
    public function begin(CanonicalIdentifier $account, AdministrativeRecoveryPurpose $purpose, string $reason): array
    {
        return DB::transaction(function () use ($account, $purpose, $reason): array {
            AdministrativeLockout::serializeChange();
            $reason = $this->reason($reason);
            $this->access->assertCurrent($account);
            $operator = $this->effects->confirm($this->access->target, $account, $purpose->value, $reason);
            $flow = $this->proofs->issueAdministrativeRecovery($account, $purpose, $this->access);
            $this->effects->initiated($this->access->target, $account, $flow['id'], $purpose, $operator, $reason);

            return $flow;
        }, 3);
    }

    /** Explicit, independent restoration of the same protected identity. */
    public function restore(CanonicalIdentifier $account, AccountState $before, int $version, string $reason): int
    {
        if (! in_array($before, [AccountState::Locked, AccountState::Suspended, AccountState::Deactivated], true)) {
            throw new InvalidArgumentException('Protected recovery unavailable.');
        }

        return DB::transaction(function () use ($account, $before, $version, $reason): int {
            AdministrativeLockout::serializeChange();
            $reason = $this->reason($reason);
            $this->access->assertCurrent($account);
            $operator = $this->effects->confirm($this->access->target, $account, 'restore-protected-owner', $reason);
            $next = $this->states->write($account, $before, AccountState::Active, $version, $operator, $reason);
            SecurityAccounts::revokeSessions($account->value, 'Protected account restored');
            $this->proofs->close($account->value);
            $this->effects->restored($this->access->target, $account, $before, $next, $operator, $reason);

            return $next;
        }, 3);
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Protected recovery unavailable.');
        }

        return $reason;
    }
}
