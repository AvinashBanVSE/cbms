<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\CanonicalIngress;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Shared installed-Main-Portal and account-binding guard for protected adapters. */
final class MainPortalInstallationAccess
{
    public function resolve(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
    ): string {
        if ($ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Main Portal ingress unavailable.');
        }

        $portal = DB::table('main_portal_identity as portal')
            ->join('installation_controls as control', 'control.target_id', '=', 'portal.target_id')
            ->where('portal.target_id', $target->value)
            ->where('control.state', 'installed')
            ->sharedLock()
            ->value('portal.id');
        if (! is_string($portal)) {
            throw new InvalidArgumentException('Main Portal is not installed.');
        }
        if (! DB::table('main_account_bindings')->where('user_id', $account->value)
            ->where('portal_id', $portal)->exists()) {
            throw new InvalidArgumentException('Main Portal account binding unavailable.');
        }

        return $portal;
    }
}
