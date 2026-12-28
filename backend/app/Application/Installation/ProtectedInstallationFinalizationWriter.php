<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\AccountIdentity\AccountStateWriter;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Non-serving atomic writer for the protected installation boundary.
 *
 * The writer consumes an already admitted plan and a credential-material
 * provider. It never acquires credentials, sends proof, or enables a route.
 * Production must keep the provider unbound until its canonical proof flow is
 * qualified; isolated tests may provide synthetic material explicitly.
 */
final class ProtectedInstallationFinalizationWriter
{
    private const OWNER = 'protected-installation';

    private const OPERATION = 'installation.finalize';

    public function __construct(
        private readonly DomainTransactionBoundary $transactions,
        private readonly ProtectedConsoleAuthority $console,
        private readonly ExecutionTransaction $execution,
        private readonly ProtectedInstallationFinalizationReadiness $readiness,
        private readonly ProtectedInstallationCredentialMaterialProvider $credentials,
        private readonly AccountStateWriter $accounts = new AccountStateWriter,
    ) {}

    public function commit(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        InstallationFinalizationAdmission $admission,
        string $requestKey,
    ): ProtectedInstallationCommitResult {
        $this->assertAdmission($plan, $reconciliation, $admission);
        if (trim($requestKey) === '' || strlen($requestKey) > 255) {
            throw new InvalidArgumentException('Installation finalization request unavailable.');
        }
        $this->console->assertAuthorized($plan->target, ProtectedConsolePurpose::MainPortalInstallation);
        $material = $this->credentials->material($plan, $admission);
        $fingerprint = hash('sha256', json_encode([
            'target' => $plan->target->value,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
            'input_fingerprint' => $plan->inputFingerprint,
            'confirmation_fingerprint' => $admission->confirmationFingerprint,
        ], JSON_THROW_ON_ERROR));
        $binding = hash('sha256', json_encode([
            'target' => $plan->target->value,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
            'operator_reference' => $plan->operatorReference,
        ], JSON_THROW_ON_ERROR));
        $result = null;

        $outcome = $this->execution->execute(
            self::OWNER,
            self::OPERATION,
            $plan->target->value,
            $requestKey,
            $fingerprint,
            $plan->operatorReference,
            function (string $attempt) use ($plan, $reconciliation, $material, &$result): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use (
                    $attempt, $plan, $reconciliation, $material, &$result,
                ): ExecutionOutcome {
                    $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
                        ->lockForUpdate()->first(['state', 'generation']);
                    $secret = DB::table('deployment_secrets')->where('id', $plan->secretId)
                        ->where('target_id', $plan->target->value)->lockForUpdate()
                        ->first(['id', 'state', 'generation', 'expires_at']);
                    $controlValues = is_object($control) ? get_object_vars($control) : [];
                    $secretValues = is_object($secret) ? get_object_vars($secret) : [];
                    $controlState = $controlValues['state'] ?? null;
                    $controlGeneration = filter_var($controlValues['generation'] ?? null, FILTER_VALIDATE_INT);
                    $secretState = $secretValues['state'] ?? null;
                    $secretGeneration = filter_var($secretValues['generation'] ?? null, FILTER_VALIDATE_INT);
                    $expiresValue = $secretValues['expires_at'] ?? null;
                    $expiresAt = is_string($expiresValue) ? CarbonImmutable::parse($expiresValue) : null;
                    if ($controlState !== 'preparing'
                        || $controlGeneration !== $plan->generation
                        || $secretState !== 'issued'
                        || $secretGeneration !== $plan->generation
                        || $expiresAt === null || CarbonImmutable::now()->gte($expiresAt)
                        || $reconciliation->reconciledAt->gte($expiresAt)
                        || DB::table('main_portal_identity')->exists()
                        || DB::table('user_masters')->where('id', $plan->accountSubject->value)->exists()
                        || DB::table('user_masters')->whereRaw('lower(email) = ?', [strtolower($plan->email)])->exists()
                        || DB::table('owner_masters')->whereIn('id', array_map(
                            static fn (CanonicalIdentifier $owner): string => $owner->value,
                            $plan->owners,
                        ))->count() !== count($plan->owners)) {
                        throw new InvalidArgumentException('Installation finalization prerequisites are unavailable.');
                    }

                    $this->readiness->assertReady($plan, $reconciliation);
                    $this->assertCredentialMaterial($material, $expiresAt, $plan);
                    $ownerSetup = DB::table('installation_owner_setups')
                        ->where('target_id', $plan->target->value)
                        ->where('secret_id', $plan->secretId)
                        ->where('generation', $plan->generation)
                        ->where('account_id', $plan->accountSubject->value)
                        ->where('fingerprint', $plan->inputFingerprint)
                        ->where('mode', $plan->credentialMode)
                        ->whereNull('closed_at')->whereNull('consumed_at')
                        ->where('expires_at', '>', now())
                        ->lockForUpdate()->first();
                    if ($ownerSetup !== null) {
                        // The writer must not commit from a proof-only setup
                        // row. Credential and mandatory TOTP evidence must be
                        // complete before the atomic installation transaction.
                        InstallationOwnerRecords::requireComplete($ownerSetup);
                    }
                    $portal = CanonicalIdentifier::generate();
                    $ownershipSet = CanonicalIdentifier::generate();
                    $professional = CanonicalIdentifier::generate();
                    $role = CanonicalIdentifier::generate();
                    $assignment = CanonicalIdentifier::generate();
                    $now = now();

                    DB::table('ownership_sets')->insert([
                        'id' => $ownershipSet->value, 'business_type' => 'main', 'business_id' => $portal->value,
                        'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('main_portal_identity')->insert([
                        'slot' => 1, 'id' => $portal->value, 'target_id' => $plan->target->value,
                        'ownership_set_id' => $ownershipSet->value, 'legal_name' => $plan->legalName,
                        'legal_form' => $plan->legalForm, 'created_at' => $now,
                    ]);
                    DB::table('main_portal_professional_identity')->insert([
                        'id' => $professional->value, 'portal_id' => $portal->value,
                        'trading_name' => $plan->professionalName,
                        'association_reference' => $plan->professionalAssociationReference,
                        'created_at' => $now,
                    ]);
                    foreach ($plan->owners as $owner) {
                        $link = CanonicalIdentifier::generate();
                        DB::table('ownership_links')->insert([
                            'id' => $link->value, 'set_id' => $ownershipSet->value,
                            'owner_id' => $owner->value, 'created_at' => $now,
                        ]);
                        DB::table('ownership_change_history')->insert([
                            'id' => CanonicalIdentifier::generate()->value, 'link_id' => $link->value,
                            'set_id' => $ownershipSet->value, 'owner_id' => $owner->value,
                            'action' => 'added', 'operation_reference' => $attempt,
                            'actor_reference' => $plan->operatorReference, 'recorded_at' => $now,
                        ]);
                    }

                    DB::table('user_masters')->insert([
                        'id' => $plan->accountSubject->value, 'email' => strtolower($plan->email),
                        'email_verified' => true, 'state' => AccountState::PendingVerification->value,
                        'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('main_account_bindings')->insert([
                        'user_id' => $plan->accountSubject->value, 'portal_id' => $portal->value,
                        'created_at' => $now,
                    ]);
                    DB::table('credential_identities')->insert([
                        'user_id' => $plan->accountSubject->value, 'password_hash' => $material->passwordHash,
                        'established_at' => $material->passwordEstablishedAt,
                        'generation' => 1, 'mfa_reenrollment_required' => false,
                    ]);
                    DB::table('password_history')->insert([
                        'id' => CanonicalIdentifier::generate()->value, 'user_id' => $plan->accountSubject->value,
                        'hash' => $material->passwordHash, 'created_at' => $material->passwordEstablishedAt,
                    ]);
                    $totpSecret = null;
                    try {
                        $totpSecret = Crypt::decryptString($material->encryptedTotpSecret);
                        if (strlen($totpSecret) !== 20) {
                            throw new InvalidArgumentException('Protected installation authenticator is unavailable.');
                        }
                        DB::table('totp_authenticators')->insert([
                            'user_id' => $plan->accountSubject->value,
                            'encrypted_secret' => $material->encryptedTotpSecret,
                            'last_step' => $material->totpLastStep, 'enrolled_at' => $material->totpEnrolledAt,
                        ]);
                        DB::table('totp_challenge_state')->insert(['user_id' => $plan->accountSubject->value]);
                    } catch (\Throwable) {
                        throw new InvalidArgumentException('Protected installation authenticator is unavailable.');
                    } finally {
                        if (is_string($totpSecret) && function_exists('sodium_memzero')) {
                            sodium_memzero($totpSecret);
                        }
                    }
                    $this->accounts->write(
                        $plan->accountSubject,
                        AccountState::PendingVerification,
                        AccountState::Active,
                        1,
                        'protected-installation:'.$attempt,
                        'Protected installation finalization',
                    );
                    DB::table('protected_root_identity')->insert([
                        'slot' => 1, 'portal_id' => $portal->value,
                        'account_id' => $plan->accountSubject->value,
                        'role_id' => $role->value, 'assignment_id' => $assignment->value,
                        'created_at' => $now,
                    ]);
                    DB::table('deployment_secrets')->where('id', $plan->secretId)->update([
                        'state' => 'consumed', 'consumed_at' => now(),
                    ]);
                    DB::table('installation_controls')->where('target_id', $plan->target->value)->update([
                        'state' => 'installed', 'installed_at' => now(),
                    ]);
                    if ($ownerSetup !== null && DB::table('installation_owner_setups')->where('id', $ownerSetup->id)
                        ->whereNull('closed_at')->whereNull('consumed_at')->update(
                            InstallationOwnerRecords::erase() + ['consumed_at' => now()]
                        ) !== 1) {
                        throw new InvalidArgumentException('Protected owner setup changed during commit.');
                    }
                    $userCode = DB::table('user_masters')->where('id', $plan->accountSubject->value)->value('user_code');
                    if (! is_string($userCode) || preg_match('/^[A-Z]{2}[0-9]{4}$/D', $userCode) !== 1) {
                        throw new InvalidArgumentException('Protected installation User Code unavailable.');
                    }
                    $result = new ProtectedInstallationCommitResult(
                        $plan->target, $portal, $plan->accountSubject, $userCode, $role, $assignment, $plan->generation,
                    );

                    return new ExecutionOutcome('installed:'.$plan->target->value.':'.$plan->generation, [
                        'target' => $plan->target->value, 'secret_id' => $plan->secretId,
                        'generation' => $plan->generation, 'portal' => $portal->value,
                        'account' => $plan->accountSubject->value, 'user_code' => $userCode,
                        'protected_role' => $role->value, 'protected_assignment' => $assignment->value,
                        'outcome' => 'installed', 'serving' => false,
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if ($result instanceof ProtectedInstallationCommitResult) {
            return $result;
        }
        if ($outcome !== 'installed:'.$plan->target->value.':'.$plan->generation) {
            throw new InvalidArgumentException('Installation finalization outcome unavailable.');
        }

        return $this->replayResult($plan);
    }

    private function assertAdmission(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        InstallationFinalizationAdmission $admission,
    ): void {
        if ($plan->target->value !== $reconciliation->target->value
            || $plan->secretId !== $reconciliation->secretId
            || $plan->generation !== $reconciliation->generation
            || $plan->inputFingerprint !== $reconciliation->inputFingerprint
            || $admission->target->value !== $plan->target->value
            || $admission->secretId !== $plan->secretId
            || $admission->generation !== $plan->generation
            || $admission->inputFingerprint !== $plan->inputFingerprint) {
            throw new InvalidArgumentException('Installation finalization admission mismatch.');
        }
    }

    private function assertCredentialMaterial(
        ProtectedInstallationCredentialMaterial $material,
        CarbonImmutable $expiresAt,
        InstallationStagingPlan $plan,
    ): void {
        if ($material->target->value !== $plan->target->value
            || $material->generation !== $plan->generation
            || $material->account->value !== $plan->accountSubject->value
            || $material->passwordEstablishedAt->gte($expiresAt) || $material->totpEnrolledAt->gte($expiresAt)) {
            throw new InvalidArgumentException('Protected installation credential material binding is unavailable.');
        }
    }

    private function replayResult(InstallationStagingPlan $plan): ProtectedInstallationCommitResult
    {
        $row = DB::table('main_portal_identity as portal')
            ->join('protected_root_identity as root', 'root.portal_id', '=', 'portal.id')
            ->join('user_masters as account', 'account.id', '=', 'root.account_id')
            ->where('portal.target_id', $plan->target->value)
            ->first(['portal.id as portal_id', 'root.account_id', 'root.role_id', 'root.assignment_id', 'account.user_code']);
        $values = is_object($row) ? get_object_vars($row) : [];
        if (! is_string($values['user_code'] ?? null)
            || ! is_string($values['portal_id'] ?? null)
            || ! is_string($values['account_id'] ?? null)
            || ! is_string($values['role_id'] ?? null)
            || ! is_string($values['assignment_id'] ?? null)) {
            throw new InvalidArgumentException('Committed installation result unavailable.');
        }

        return new ProtectedInstallationCommitResult(
            $plan->target,
            CanonicalIdentifier::fromString($values['portal_id']),
            CanonicalIdentifier::fromString($values['account_id']),
            $values['user_code'],
            CanonicalIdentifier::fromString($values['role_id']),
            CanonicalIdentifier::fromString($values['assignment_id']),
            $plan->generation,
        );
    }
}
