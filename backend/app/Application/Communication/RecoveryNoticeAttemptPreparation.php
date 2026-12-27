<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;

/**
 * Creates one provider-neutral Prepared Recovery Notice Attempt from the
 * committed intent and the currently eligible route. It never invokes a
 * provider adapter; dispatch admission remains a separate boundary.
 */
final readonly class RecoveryNoticeAttemptPreparation
{
    public function __construct(
        private ProviderAdapterRegistry $adapters,
        private RecoveryNoticeAttemptLedger $attempts,
    ) {}

    /**
     * @throws \InvalidArgumentException when the intent, destination or route
     *                                   is not currently eligible.
     */
    public function prepare(CanonicalIdentifier $intent, CanonicalIdentifier $account): CanonicalIdentifier
    {
        $resolved = (new RecoveryNoticeIntentResolver($this->adapters))->resolveWithEligibleRoute($intent, $account);

        return DB::transaction(
            fn (): CanonicalIdentifier => $this->attempts->prepare($resolved['intent'], $resolved['route']),
            3,
        );
    }
}
