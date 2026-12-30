<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority before immutable SLA warning derivation is persisted. */
final readonly class AuthorizedSupportSlaWarningOperations
{
    public function __construct(
        private SupportSlaWarningLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    /** @return list<CanonicalIdentifier> */
    public function emitForMeasurement(
        CanonicalIdentifier $measurement,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $this->authority->verify('support_sla_warnings.emit', $actor, [], [
            'record_family' => 'support', 'record_type' => 'support_ticket_sla_warning',
            'measurement_id' => $measurement->value,
        ], $reason);

        return $this->ledger->emitForMeasurement($measurement, $actor, $reason);
    }
}
