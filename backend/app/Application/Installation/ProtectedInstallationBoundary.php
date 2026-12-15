<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\DomainTransactionBoundary;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-serving GF-02A boundary: GF-05C alone may bind qualified proof and execute installation. */
final class ProtectedInstallationBoundary
{
    public function __construct(
        private readonly DomainTransactionBoundary $transactions,
        private readonly ProtectedConsoleAuthority $console,
    ) {}

    /** Read-only existing-owner recovery reference, not a credential, proof or recovery action. */
    public function existingOwnerRecovery(CanonicalIdentifier $target): CanonicalIdentifier
    {
        return $this->ownerAccount($target, ProtectedConsolePurpose::ExistingOwnerRecovery);
    }

    /** Read-only protected-owner reference for the separately authorized emergency session operation. */
    public function emergencySessionRevocationAccount(CanonicalIdentifier $target): CanonicalIdentifier
    {
        return $this->ownerAccount($target, ProtectedConsolePurpose::EmergencySessionRevocation);
    }

    private function ownerAccount(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): CanonicalIdentifier
    {
        $this->console->assertAuthorized($target, $purpose);

        $result = $this->transactions->protectedInstallation(function () use ($target): CanonicalIdentifier {
            $row = DB::table('installation_controls')->where('target_id', $target->value)
                ->where('state', 'installed')->lockForUpdate()->first();
            if ($row === null) {
                throw new InvalidArgumentException('No installed protected owner.');
            }
            $account = DB::table('protected_root_identity as r')->join('main_portal_identity as p', 'r.portal_id', '=', 'p.id')
                ->where('p.target_id', $target->value)->value('r.account_id');
            if (! is_string($account)) {
                throw new InvalidArgumentException('Protected identity integrity failure.');
            }

            return CanonicalIdentifier::fromString($account);
        });
        if (! $result instanceof CanonicalIdentifier) {
            throw new InvalidArgumentException('Protected recovery integrity failure.');
        }

        return $result;
    }

    /** INS.R023, for the qualified console only; no session or secret is issued. */
    public function committedOwnerCode(
        CanonicalIdentifier $target,
        CanonicalIdentifier $intendedAccount,
        ProtectedOwnerHandover $handover,
    ): string {
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::ProtectedOwnerCodeHandover);
        $code = $this->transactions->protectedInstallation(function () use ($target, $intendedAccount, $handover): string {
            /** @var object{generation: int}|null $control */
            $control = DB::table('installation_controls')->where('target_id', $target->value)
                ->where('state', 'installed')->lockForUpdate()->first();
            if ($control === null || ! DB::table('deployment_secrets')->where('target_id', $target->value)
                ->where('generation', $control->generation)->where('state', 'consumed')->exists()) {
                throw new InvalidArgumentException('Handover unavailable.');
            }
            $code = DB::table('protected_root_identity as root')->join('main_portal_identity as portal', 'portal.id', '=', 'root.portal_id')
                ->join('main_account_bindings as binding', function (JoinClause $join): void {
                    $join->on('binding.user_id', '=', 'root.account_id')->on('binding.portal_id', '=', 'root.portal_id');
                })->join('user_masters as account', 'account.id', '=', 'root.account_id')
                ->where('portal.target_id', $target->value)->where('root.account_id', $intendedAccount->value)
                ->value('account.user_code');
            if (! is_string($code) || preg_match('/^[A-Z]{2}[0-9]{4}$/D', $code) !== 1) {
                throw new InvalidArgumentException('Handover unavailable.');
            }
            $handover->assertVerifiedSubject($target, $intendedAccount);
            $handover->recordAuthorizedDisclosure($target, $intendedAccount);

            return $code;
        });
        if (! is_string($code)) {
            throw new InvalidArgumentException('Handover unavailable.');
        }

        return $code;
    }

    /** Prevent a metadata object or raw secret from becoming a live bootstrap operation. */
    public function finalize(): never
    {
        throw new InvalidArgumentException('Installation finalization is not available before GF-05C.');
    }
}
