<?php

declare(strict_types=1);

namespace App\Application\AccountIdentity;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SessionPolicy;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Purpose-bound account mutation. No API or unqualified safeguard is registered. */
final readonly class AccountLifecycle
{
    public function __construct(
        private CentralAuthorization $authorization,
        private AuthorityChangeGuard $safeguards,
        private AccountStateWriter $writer = new AccountStateWriter,
        private SessionPolicy $policy = new SessionPolicy,
    ) {}

    public function administer(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $target,
        AccountState $before,
        AccountState $after,
        int $version,
        string $reason,
    ): int {
        if ($after === AccountState::Locked || ($before === AccountState::PendingVerification && $after === AccountState::Active)) {
            throw new InvalidArgumentException('Account transition unavailable.');
        }

        return DB::transaction(function () use ($actor, $session, $secret, $target, $before, $after, $version, $reason): int {
            AdministrativeLockout::serializeChange();
            $this->authorization->accountLifecycle($actor, $session, $secret, $target);

            return $this->apply('accounts.lifecycle', $actor->account, $target, $before, $after, $version, $reason);
        }, 3);
    }

    /** The owning guard verifies the completed setup process and current account eligibility. */
    public function activateAfterSetup(CanonicalIdentifier $account, int $version, string $reason): int
    {
        return DB::transaction(function () use ($account, $version, $reason): int {
            AdministrativeLockout::serializeChange();
            $subject = SecurityAccounts::lock($account);
            if (! $subject->email_verified || SecurityAccounts::isProtected($account->value)
                || ! DB::table('credential_identities')->where('user_id', $account->value)->whereNotNull('password_hash')->exists()
                || ($this->policy->mandatoryMfa && ! DB::table('totp_authenticators')->where('user_id', $account->value)->exists())) {
                throw new InvalidArgumentException('Account transition unavailable.');
            }

            return $this->apply('accounts.activate_after_setup', $account, $account, AccountState::PendingVerification, AccountState::Active, $version, $reason);
        }, 3);
    }

    /** Available only to the qualified account-security decision and its mandatory evidence. */
    public function lockForSecurity(CanonicalIdentifier $account, int $version, string $reason): int
    {
        return DB::transaction(function () use ($account, $version, $reason): int {
            AdministrativeLockout::serializeChange();

            return $this->apply('accounts.security_lock', null, $account, AccountState::Active, AccountState::Locked, $version, $reason);
        }, 3);
    }

    private function apply(
        string $operation,
        ?CanonicalIdentifier $actor,
        CanonicalIdentifier $account,
        AccountState $before,
        AccountState $after,
        int $version,
        string $reason,
    ): int {
        $reason = trim($reason);
        $next = $this->writer->write($account, $before, $after, $version, $actor === null ? 'account-security' : $actor->value, $reason);
        $binding = SecurityAccounts::binding($account->value);
        $prior = ['account_id' => $account->value, 'context_kind' => $binding['kind'], 'business_id' => $binding['business'],
            'state' => $before->value, 'version' => $version];
        $this->safeguards->verify($operation, $actor, $prior, [...$prior, 'state' => $after->value, 'version' => $next], $reason);

        return $next;
    }
}
