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
 * Source-owned, non-serving staging boundary for one verified installation attempt.
 * It returns a bounded plan only; atomic installation remains a later package.
 */
final class ProtectedInstallationStaging implements ProtectedInstallationStagingContract
{
    private const OWNER = 'protected-installation';

    private const PREPARE_OPERATION = 'installation.stage';

    private const RECONCILE_OPERATION = 'installation.stage-reconcile';

    public function __construct(
        private readonly DomainTransactionBoundary $transactions,
        private readonly ProtectedConsoleAuthority $console,
        private readonly ExecutionTransaction $execution,
    ) {}

    public function prepare(InstallationInput $input, InstallationSecretVerification $verification): InstallationStagingPlan
    {
        if ($input->target->value !== $verification->target->value) {
            throw new InvalidArgumentException('Installation staging target mismatch.');
        }
        $this->console->assertAuthorized($input->target, ProtectedConsolePurpose::MainPortalInstallation);
        $fingerprint = self::fingerprintInput($input, $verification);
        $binding = self::binding($input->target, $verification);
        $requestKey = hash('sha256', self::PREPARE_OPERATION.':'.$fingerprint);
        $plan = null;

        $outcome = $this->execution->execute(
            self::OWNER,
            self::PREPARE_OPERATION,
            $input->target->value,
            $requestKey,
            $fingerprint,
            $verification->operatorReference,
            function () use ($input, $verification, $fingerprint, &$plan): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($input, $verification, $fingerprint, &$plan): ExecutionOutcome {
                    /** @var object{state:string,generation:int|string}|null $control */
                    $control = DB::table('installation_controls')->where('target_id', $input->target->value)
                        ->sharedLock()->first(['state', 'generation']);
                    /** @var object{id:string,state:string,generation:int|string,expires_at:string}|null $secret */
                    $secret = DB::table('deployment_secrets')->where('id', $verification->secretId)
                        ->where('target_id', $input->target->value)->sharedLock()
                        ->first(['id', 'state', 'generation', 'expires_at']);
                    if ($control === null || $control->state !== 'preparing'
                        || (int) $control->generation !== $verification->generation
                        || $secret === null || $secret->state !== 'issued'
                        || (int) $secret->generation !== $verification->generation
                        || CarbonImmutable::now()->gte(CarbonImmutable::parse($secret->expires_at))
                        || DB::table('main_portal_identity')->exists()
                        // INS.R011/R013 and Master §15.13 bind the staged subject
                        // to a new, exclusive Main Portal account. A pre-existing
                        // User Account cannot be reused as the protected Owner.
                        || DB::table('user_masters')->where('id', $input->accountSubject->value)->exists()
                        // INS.R013 requires an exact, non-duplicate owner email;
                        // reject a collision before a bounded plan is returned.
                        || DB::table('user_masters')->whereRaw('lower(email) = ?', [strtolower($input->email)])->exists()
                        || DB::table('owner_masters')->whereIn('id', array_map(
                            static fn (CanonicalIdentifier $owner): string => $owner->value,
                            $input->owners,
                        ))->count() !== count($input->owners)) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $input->target->value,
                            'operator_reference' => $verification->operatorReference,
                            'secret_id' => $verification->secretId,
                            'generation' => $verification->generation,
                            'outcome' => 'unavailable',
                            'state' => $control === null ? 'uninitialized' : $control->state,
                        ]);
                    }

                    $plan = self::plan($input, $verification, $fingerprint);

                    return new ExecutionOutcome('staged:'.$verification->secretId.':'.$verification->generation, [
                        'target' => $input->target->value,
                        'operator_reference' => $verification->operatorReference,
                        'secret_id' => $verification->secretId,
                        'generation' => $verification->generation,
                        'outcome' => 'staged',
                        'state' => 'preparing',
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if ($outcome === 'rejected:unavailable') {
            throw new InvalidArgumentException('Installation staging prerequisites are unavailable.');
        }
        if ($plan instanceof InstallationStagingPlan) {
            return $plan;
        }
        if (preg_match('/^staged:([^:]+):(\d+)$/D', $outcome) !== 1) {
            throw new InvalidArgumentException('Installation staging outcome is unavailable.');
        }

        return self::plan($input, $verification, $fingerprint);
    }

    /**
     * Reconciles a previously returned plan immediately before a later producer.
     * It does not consume proof, create installation records or authorize serving.
     */
    public function reconcile(
        InstallationStagingPlan $plan,
        InstallationSecretVerification $verification,
    ): InstallationStagingReconciliation {
        if ($plan->target->value !== $verification->target->value
            || $plan->secretId !== $verification->secretId
            || $plan->generation !== $verification->generation
            || $plan->operatorReference !== $verification->operatorReference) {
            throw new InvalidArgumentException('Installation staging reconciliation binding mismatch.');
        }
        $this->console->assertAuthorized($plan->target, ProtectedConsolePurpose::MainPortalInstallation);
        $fingerprint = self::fingerprintPlan($plan);
        if (! hash_equals($plan->inputFingerprint, $fingerprint)) {
            throw new InvalidArgumentException('Installation staging plan integrity is unavailable.');
        }
        $binding = self::binding($plan->target, $verification);
        $requestKey = hash('sha256', self::RECONCILE_OPERATION.':'.$fingerprint);
        $reconciled = null;

        $outcome = $this->execution->execute(
            self::OWNER,
            self::RECONCILE_OPERATION,
            $plan->target->value,
            $requestKey,
            $fingerprint,
            $verification->operatorReference,
            function () use ($plan, $verification, $fingerprint, &$reconciled): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($plan, $verification, $fingerprint, &$reconciled): ExecutionOutcome {
                    /** @var object{state:string,generation:int|string}|null $control */
                    $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
                        ->sharedLock()->first(['state', 'generation']);
                    /** @var object{id:string,state:string,generation:int|string,expires_at:string}|null $secret */
                    $secret = DB::table('deployment_secrets')->where('id', $verification->secretId)
                        ->where('target_id', $plan->target->value)->sharedLock()
                        ->first(['id', 'state', 'generation', 'expires_at']);
                    if ($control === null || $control->state !== 'preparing'
                        || (int) $control->generation !== $verification->generation
                        || $secret === null || $secret->id !== $plan->secretId || $secret->state !== 'issued'
                        || (int) $secret->generation !== $verification->generation
                        || CarbonImmutable::now()->gte(CarbonImmutable::parse($secret->expires_at))
                        || DB::table('main_portal_identity')->exists()
                        // INS.R017 requires account constraints to be revalidated at
                        // the reconciliation boundary, not only during initial staging.
                        || DB::table('user_masters')->where('id', $plan->accountSubject->value)->exists()
                        || DB::table('user_masters')->whereRaw('lower(email) = ?', [strtolower($plan->email)])->exists()) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $plan->target->value,
                            'operator_reference' => $verification->operatorReference,
                            'secret_id' => $plan->secretId,
                            'generation' => $plan->generation,
                            'outcome' => 'unavailable',
                            'state' => $control === null ? 'uninitialized' : $control->state,
                        ]);
                    }

                    $reconciledAt = CarbonImmutable::now();
                    $reconciled = new InstallationStagingReconciliation(
                        $plan->target,
                        $plan->secretId,
                        $plan->generation,
                        $fingerprint,
                        $reconciledAt,
                    );

                    return new ExecutionOutcome('reconciled:'.$plan->secretId.':'.$plan->generation.':'.$reconciledAt->toIso8601String(), [
                        'target' => $plan->target->value,
                        'operator_reference' => $verification->operatorReference,
                        'secret_id' => $plan->secretId,
                        'generation' => $plan->generation,
                        'reconciled_at' => $reconciledAt->toIso8601String(),
                        'outcome' => 'reconciled',
                        'state' => 'preparing',
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if ($outcome === 'rejected:unavailable') {
            throw new InvalidArgumentException('Installation staging reconciliation prerequisites are unavailable.');
        }
        if ($reconciled instanceof InstallationStagingReconciliation) {
            return $reconciled;
        }
        if (preg_match('/^reconciled:([^:]+):(\d+):(.+)$/D', $outcome, $matches) !== 1) {
            throw new InvalidArgumentException('Installation staging reconciliation outcome is unavailable.');
        }

        return new InstallationStagingReconciliation(
            $plan->target,
            $plan->secretId,
            $plan->generation,
            $fingerprint,
            CarbonImmutable::parse($matches[3]),
        );
    }

    private static function fingerprintInput(InstallationInput $input, InstallationSecretVerification $verification): string
    {
        return hash('sha256', json_encode([
            'target' => $input->target->value,
            'operator_reference' => $verification->operatorReference,
            'ingress' => [$input->ingress->host, $input->ingress->kind, $input->ingress->generation],
            'operator_authorization' => $input->operatorAuthorization,
            'legal_name' => $input->legalName,
            'legal_form' => $input->legalForm,
            'professional_name' => $input->professionalName,
            'professional_association_reference' => $input->professionalAssociationReference,
            'owners' => array_map(static fn (CanonicalIdentifier $owner): string => $owner->value, $input->owners),
            'account_subject' => $input->accountSubject->value,
            'email' => $input->email,
            'credential_mode' => $input->credentialMode,
            'secret_id' => $verification->secretId,
            'generation' => $verification->generation,
        ], JSON_THROW_ON_ERROR));
    }

    private static function fingerprintPlan(InstallationStagingPlan $plan): string
    {
        return hash('sha256', json_encode([
            'target' => $plan->target->value,
            'operator_reference' => $plan->operatorReference,
            'ingress' => [$plan->ingress->host, $plan->ingress->kind, $plan->ingress->generation],
            'operator_authorization' => $plan->operatorAuthorization,
            'legal_name' => $plan->legalName,
            'legal_form' => $plan->legalForm,
            'professional_name' => $plan->professionalName,
            'professional_association_reference' => $plan->professionalAssociationReference,
            'owners' => array_map(static fn (CanonicalIdentifier $owner): string => $owner->value, $plan->owners),
            'account_subject' => $plan->accountSubject->value,
            'email' => $plan->email,
            'credential_mode' => $plan->credentialMode,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
        ], JSON_THROW_ON_ERROR));
    }

    private static function binding(CanonicalIdentifier $target, InstallationSecretVerification $verification): string
    {
        return hash('sha256', json_encode([
            'target' => $target->value,
            'secret_id' => $verification->secretId,
            'generation' => $verification->generation,
            'operator_reference' => $verification->operatorReference,
        ], JSON_THROW_ON_ERROR));
    }

    private static function plan(
        InstallationInput $input,
        InstallationSecretVerification $verification,
        string $fingerprint,
    ): InstallationStagingPlan {
        return new InstallationStagingPlan(
            $input->target,
            $verification->secretId,
            $verification->generation,
            $verification->operatorReference,
            $input->ingress,
            $input->operatorAuthorization,
            $input->legalName,
            $input->legalForm,
            $input->professionalName,
            $input->professionalAssociationReference,
            $input->owners,
            $input->accountSubject,
            $input->email,
            $input->credentialMode,
            $fingerprint,
        );
    }
}
