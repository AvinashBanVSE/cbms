<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\DomainTransactionBoundary;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-serving GF-02A boundary: GF-05C alone may bind qualified proof and execute installation. */
final class ProtectedInstallationBoundary
{
    public function __construct(private readonly DomainTransactionBoundary $transactions) {}

    public function assertConsoleEntry(string $entry): void
    {
        if ($entry !== 'authenticated-authorized-console') {
            throw new InvalidArgumentException('Installation requires authorized console entry.');
        }
    }

    /** Read-only existing-owner recovery reference, not a credential, proof or recovery action. */
    public function existingOwnerRecovery(CanonicalIdentifier $target): CanonicalIdentifier
    {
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

    /** Prevent a metadata object or raw secret from becoming a live bootstrap operation. */
    public function finalize(): never
    {
        throw new InvalidArgumentException('Installation finalization is not available before GF-05C.');
    }
}
