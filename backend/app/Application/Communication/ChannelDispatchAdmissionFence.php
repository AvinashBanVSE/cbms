<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Serializes channel lifecycle/effective-selection changes with future dispatch admission. */
final class ChannelDispatchAdmissionFence
{
    public static function acquire(CanonicalIdentifier $catalogue): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Channel dispatch admission requires its owning transaction.');
        }
        // Preserve the shared order: security fence, channel admission fence, then catalogue/version rows.
        SecurityChangeFence::assertHeld();
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            'communication-channel-admission:'.$catalogue->value,
        ]);
    }
}
