<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\RecoveryNoticeAttemptLedger;
use App\Application\Communication\RecoveryNoticeDeliveryLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Tests\TestCase;

final class RecoveryNoticeDeliveryLedgerTest extends TestCase
{
    public function test_materialization_requires_the_owning_transaction(): void
    {
        $this->expectExceptionMessage('Recovery Notice Delivery work requires its owning transaction.');

        (new RecoveryNoticeDeliveryLedger)->materializePending(
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
        );
    }

    public function test_suppression_requires_the_owning_transaction(): void
    {
        $this->expectExceptionMessage('Recovery Notice Delivery work requires its owning transaction.');

        (new RecoveryNoticeDeliveryLedger)->suppressForNotDispatched(
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'qualified_route_unavailable',
        );
    }

    public function test_prepared_attempt_cleanup_requires_the_owning_transaction(): void
    {
        $this->expectExceptionMessage('Recovery Notice Attempt work requires its owning transaction.');

        (new RecoveryNoticeAttemptLedger)->cancelPreparedIfOpen(CanonicalIdentifier::generate());
    }
}
