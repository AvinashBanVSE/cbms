<?php

declare(strict_types=1);

namespace App\Application\Installation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Source-owned, read-only database readiness checks for one exact staged
 * installation. It does not create records, consume secrets or enable serving.
 */
final readonly class ProtectedInstallationDatabaseReadiness
{
    /** @var list<string> */
    private const REQUIRED_TABLES = [
        'installation_controls',
        'deployment_secrets',
        'execution_attempts',
        'owner_masters',
        'main_portal_identity',
        'user_masters',
    ];

    public function assertReady(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): CarbonImmutable {
        if ($plan->target->value !== $reconciliation->target->value
            || $plan->secretId !== $reconciliation->secretId
            || $plan->generation !== $reconciliation->generation
            || $plan->inputFingerprint !== $reconciliation->inputFingerprint
            || ! hash_equals($plan->computedFingerprint(), $plan->inputFingerprint)) {
            throw new InvalidArgumentException('Protected installation database readiness binding is unavailable.');
        }

        foreach (self::REQUIRED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                throw new InvalidArgumentException('Protected installation database schema is unavailable.');
            }
        }

        /** @var object{state:string,generation:int|string}|null $control */
        $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
            ->sharedLock()->first(['state', 'generation']);
        /** @var object{target_id:string,generation:int|string,state:string,expires_at:string}|null $secret */
        $secret = DB::table('deployment_secrets')->where('id', $plan->secretId)
            ->where('target_id', $plan->target->value)->sharedLock()
            ->first(['target_id', 'generation', 'state', 'expires_at']);
        if ($control === null || $control->state !== 'preparing' || (int) $control->generation !== $plan->generation
            || $secret === null || $secret->state !== 'issued' || (int) $secret->generation !== $plan->generation
            || ! is_string($secret->expires_at)) {
            throw new InvalidArgumentException('Protected installation database readiness is unavailable.');
        }

        try {
            $expiresAt = CarbonImmutable::parse($secret->expires_at);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('Protected installation database readiness is unavailable.', previous: $exception);
        }
        if (CarbonImmutable::now()->gte($expiresAt)
            || $reconciliation->reconciledAt->gte($expiresAt)
            || DB::table('main_portal_identity')->exists()
            || DB::table('user_masters')->where('id', $plan->accountSubject->value)->exists()
            || DB::table('user_masters')->whereRaw('lower(email) = ?', [strtolower($plan->email)])->exists()
            || DB::table('owner_masters')->whereIn('id', array_map(
                static fn ($owner): string => $owner->value,
                $plan->owners,
            ))->count() !== count($plan->owners)) {
            throw new InvalidArgumentException('Protected installation database readiness facts are unavailable.');
        }

        return $expiresAt;
    }
}
