<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;

/** Serializes channel lifecycle/effective-selection changes with future dispatch admission. */
final class ChannelDispatchAdmissionFence
{
    public static function acquire(CanonicalIdentifier $catalogue): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            'communication-channel-admission:'.$catalogue->value,
        ]);
    }
}
