<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Revalidates the exact finalization boundary without installing or serving.
 * The later atomic writer must consume this admission in the same protected
 * integration and revalidate all mutable facts again before commit.
 */
final class ProtectedInstallationFinalizationAdmission implements ProtectedInstallationFinalizationAdmissionContract
{
    private const OWNER = 'protected-installation';

    private const OPERATION = 'installation.finalization-admit';

    public function __construct(
        private readonly DomainTransactionBoundary $transactions,
        private readonly ProtectedConsoleAuthority $console,
        private readonly ExecutionTransaction $execution,
        private readonly ProtectedInstallationFinalizationReadiness $readiness,
    ) {}

    public function admit(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        string $confirmation,
        string $requestKey,
    ): InstallationFinalizationAdmission {
        $this->assertBinding($plan, $reconciliation);
        $confirmation = trim($confirmation);
        if ($confirmation === '' || strlen($confirmation) > 255 || trim($requestKey) === '' || strlen($requestKey) > 255) {
            throw new InvalidArgumentException('Installation confirmation unavailable.');
        }
        $this->console->assertAuthorized($plan->target, ProtectedConsolePurpose::MainPortalInstallation);

        $confirmationFingerprint = hash('sha256', $confirmation);
        $fingerprint = hash('sha256', json_encode([
            'target' => $plan->target->value,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
            'input_fingerprint' => $plan->inputFingerprint,
            'confirmation_fingerprint' => $confirmationFingerprint,
        ], JSON_THROW_ON_ERROR));
        $binding = hash('sha256', json_encode([
            'target' => $plan->target->value,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
            'operator_reference' => $plan->operatorReference,
        ], JSON_THROW_ON_ERROR));
        $admitted = null;

        $outcome = $this->execution->execute(
            self::OWNER,
            self::OPERATION,
            $plan->target->value,
            $requestKey,
            $fingerprint,
            $plan->operatorReference,
            function () use ($plan, $reconciliation, $confirmationFingerprint, &$admitted): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($plan, $reconciliation, $confirmationFingerprint, &$admitted): ExecutionOutcome {
                    /** @var object{state:string,generation:int|string}|null $control */
                    $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
                        ->lockForUpdate()->first(['state', 'generation']);
                    /** @var object{id:string,state:string,generation:int|string,expires_at:string}|null $secret */
                    $secret = DB::table('deployment_secrets')->where('id', $plan->secretId)
                        ->where('target_id', $plan->target->value)->lockForUpdate()
                        ->first(['id', 'state', 'generation', 'expires_at']);
                    if ($control === null || $control->state !== 'preparing'
                        || (int) $control->generation !== $plan->generation
                        || $secret === null || $secret->state !== 'issued'
                        || (int) $secret->generation !== $plan->generation
                        || CarbonImmutable::now()->gte(CarbonImmutable::parse($secret->expires_at))
                        || DB::table('main_portal_identity')->exists()
                        || DB::table('user_masters')->where('id', $plan->accountSubject->value)->exists()
                        || DB::table('user_masters')->whereRaw('lower(email) = ?', [strtolower($plan->email)])->exists()
                        || DB::table('owner_masters')->whereIn('id', array_map(
                            static fn (CanonicalIdentifier $owner): string => $owner->value,
                            $plan->owners,
                        ))->count() !== count($plan->owners)) {
                        throw new InvalidArgumentException('Installation finalization prerequisites are unavailable.');
                    }
                    if ($reconciliation->reconciledAt->gte(CarbonImmutable::parse($secret->expires_at))) {
                        throw new InvalidArgumentException('Installation finalization proof expired.');
                    }

                    // This is the only integration point for owner proofs,
                    // protected communication qualification and initial
                    // configuration evidence. No caller-supplied boolean is
                    // treated as proof.
                    $this->readiness->assertReady($plan, $reconciliation);
                    $admittedAt = CarbonImmutable::now();
                    $admitted = new InstallationFinalizationAdmission(
                        $plan->target,
                        $plan->secretId,
                        $plan->generation,
                        $plan->inputFingerprint,
                        $confirmationFingerprint,
                        $admittedAt,
                    );

                    return new ExecutionOutcome('admitted:'.$plan->secretId.':'.$plan->generation.':'.$confirmationFingerprint, [
                        'target' => $plan->target->value,
                        'secret_id' => $plan->secretId,
                        'generation' => $plan->generation,
                        'input_fingerprint' => $plan->inputFingerprint,
                        'confirmation_fingerprint' => $confirmationFingerprint,
                        'outcome' => 'admitted',
                        'state' => 'preparing',
                        'serving' => false,
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if ($admitted instanceof InstallationFinalizationAdmission) {
            return $admitted;
        }
        if (preg_match('/^admitted:([^:]+):(\d+):([a-f0-9]{64})$/D', $outcome, $matches) !== 1) {
            throw new InvalidArgumentException('Installation finalization admission unavailable.');
        }

        return new InstallationFinalizationAdmission(
            $plan->target,
            $matches[1],
            (int) $matches[2],
            $plan->inputFingerprint,
            $matches[3],
            CarbonImmutable::now(),
        );
    }

    private function assertBinding(InstallationStagingPlan $plan, InstallationStagingReconciliation $reconciliation): void
    {
        if ($plan->target->value !== $reconciliation->target->value
            || $plan->secretId !== $reconciliation->secretId
            || $plan->generation !== $reconciliation->generation
            || $plan->inputFingerprint !== $reconciliation->inputFingerprint
            || ! hash_equals($plan->computedFingerprint(), $plan->inputFingerprint)) {
            throw new InvalidArgumentException('Installation finalization binding mismatch.');
        }
    }
}
