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
            function () use ($plan, $reconciliation, $confirmationFingerprint, $binding, &$admitted): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($plan, $reconciliation, $confirmationFingerprint, $binding, &$admitted): ExecutionOutcome {
                    /** @var object{operator_reference:?string,state:string,generation:int|string}|null $control */
                    $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
                        ->lockForUpdate()->first(['operator_reference', 'state', 'generation']);
                    /** @var object{id:string,operator_reference:string,state:string,generation:int|string,expires_at:string}|null $secret */
                    $secret = DB::table('deployment_secrets')->where('id', $plan->secretId)
                        ->where('target_id', $plan->target->value)->lockForUpdate()
                        ->first(['id', 'operator_reference', 'state', 'generation', 'expires_at']);
                    if ($control === null || $control->state !== 'preparing'
                        || $control->operator_reference !== $plan->operatorReference
                        || (int) $control->generation !== $plan->generation
                        || $secret === null || $secret->state !== 'issued'
                        || $secret->operator_reference !== $plan->operatorReference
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

                    $this->assertCommittedStages($plan, $reconciliation, $binding);

                    // This is the only integration point for owner proofs,
                    // protected communication qualification and initial
                    // configuration evidence. No caller-supplied boolean is
                    // treated as proof.
                    $this->readiness->assertReady($plan, $reconciliation);
                    $admittedAt = CarbonImmutable::now();
                    if ($admittedAt->gte(CarbonImmutable::parse($secret->expires_at))) {
                        throw new InvalidArgumentException('Installation finalization proof expired.');
                    }
                    $admitted = new InstallationFinalizationAdmission(
                        $plan->target,
                        $plan->secretId,
                        $plan->generation,
                        $plan->inputFingerprint,
                        $confirmationFingerprint,
                        $admittedAt,
                    );

                    return new ExecutionOutcome('admitted:'.$plan->secretId.':'.$plan->generation.':'.$confirmationFingerprint.':'.$admittedAt->format('U.u'), [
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
        // A replay is a historical receipt. It must never refresh the proof clock.
        $prefix = 'admitted:'.$plan->secretId.':'.$plan->generation.':'.$confirmationFingerprint.':';
        $stamp = substr($outcome, strlen($prefix));
        if (! str_starts_with($outcome, $prefix) || preg_match('/^[0-9]{1,11}[.][0-9]{6}$/D', $stamp) !== 1) {
            throw new InvalidArgumentException('Installation finalization admission unavailable.');
        }

        return new InstallationFinalizationAdmission(
            $plan->target,
            $plan->secretId,
            $plan->generation,
            $plan->inputFingerprint,
            $confirmationFingerprint,
            CarbonImmutable::createFromTimestampUTC($stamp),
        );
    }

    /** A self-consistent plan cannot substitute for either committed staging operation. */
    private function assertCommittedStages(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        string $binding,
    ): void {
        $suffix = $plan->secretId.':'.$plan->generation;
        $expected = [
            'installation.stage' => 'staged:'.$suffix,
            'installation.stage-reconcile' => 'reconciled:'.$suffix.':'.$reconciliation->reconciledAt->toIso8601String(),
        ];
        foreach ($expected as $operation => $outcome) {
            $actual = DB::table('execution_attempts')->where('owner', self::OWNER)
                ->where('operation', $operation)->where('context_key', $plan->target->value)
                ->where('request_key', hash('sha256', $operation.':'.$plan->inputFingerprint))
                ->where('fingerprint', $plan->inputFingerprint)->where('request_binding', $binding)
                ->where('status', 'committed')->value('outcome_key');
            if ($actual !== $outcome) {
                throw new InvalidArgumentException('Committed installation staging evidence unavailable.');
            }
        }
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
