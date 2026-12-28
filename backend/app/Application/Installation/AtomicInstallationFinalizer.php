<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Internal transaction coordinator. No HTTP route or ordinary login can initiate it. */
final readonly class AtomicInstallationFinalizer
{
    public function __construct(
        private ProtectedConsoleAuthority $console,
        private DomainTransactionBoundary $transactions,
        private ExecutionTransaction $execution,
        private ProtectedInstallationFinalizationAdmissionContract $admission,
        private ProtectedInstallationFinalizationReadiness $readiness,
        private InstallationAuthorityWriter $writer,
    ) {}

    public function finalize(InstallationStagingPlan $plan, InstallationStagingReconciliation $reconciliation,
        string $confirmation, string $requestKey): void
    {
        $this->console->assertAuthorized($plan->target, ProtectedConsolePurpose::MainPortalInstallation);
        if (DB::transactionLevel() !== 0 || trim($requestKey) === '' || strlen($requestKey) > 255
            || trim($confirmation) === '' || strlen(trim($confirmation)) > 255
            || ! hash_equals($plan->computedFingerprint(), $plan->inputFingerprint)
            || $plan->target->value !== $reconciliation->target->value
            || $plan->generation !== $reconciliation->generation || $plan->secretId !== $reconciliation->secretId
            || $plan->inputFingerprint !== $reconciliation->inputFingerprint) {
            throw new InvalidArgumentException('Invalid installation request.');
        }
        $confirmationHash = hash('sha256', trim($confirmation));
        $fingerprint = hash('sha256', $plan->inputFingerprint.':'.$confirmationHash);
        $binding = hash('sha256', json_encode([$plan->target->value, $plan->secretId, $plan->generation,
            $plan->operatorReference, $plan->accountSubject->value], JSON_THROW_ON_ERROR));
        $result = $this->execution->execute(
            'protected-installation', 'installation.finalize', $plan->target->value, $requestKey,
            $fingerprint, $plan->operatorReference,
            function () use ($plan, $reconciliation, $confirmation, $confirmationHash, $requestKey): ExecutionOutcome {
                // Obtain the request lock before the domain lock, as other installation operations do.
                $receipt = $this->admission->admit($plan, $reconciliation, $confirmation, $requestKey);

                return $this->transactions->protectedInstallation(function () use ($plan, $reconciliation, $receipt, $confirmationHash): ExecutionOutcome {
                    $this->console->assertAuthorized($plan->target, ProtectedConsolePurpose::MainPortalInstallation);
                    $target = $plan->target->value;
                    $control = DB::table('installation_controls')->where('target_id', $target)
                        ->where('state', 'preparing')->where('generation', $plan->generation)
                        ->where('operator_reference', $plan->operatorReference);
                    $secret = DB::table('deployment_secrets')->where('id', $plan->secretId)
                        ->where('target_id', $target)->where('state', 'issued')->where('generation', $plan->generation)
                        ->where('operator_reference', $plan->operatorReference);
                    if ($receipt->target->value !== $target || $receipt->generation !== $plan->generation
                        || $receipt->secretId !== $plan->secretId || $receipt->inputFingerprint !== $plan->inputFingerprint
                        || $receipt->confirmationFingerprint !== $confirmationHash
                        || ! (clone $control)->lockForUpdate()->first()
                        || DB::table('main_portal_identity')->exists() || DB::table('protected_root_identity')->exists()
                        || DB::table('user_masters')->where('id', $plan->accountSubject->value)
                            ->orWhereRaw('lower(email) = lower(?)', [$plan->email])->exists()) {
                        throw new InvalidArgumentException('Installation authority unavailable.');
                    }
                    $deadline = (clone $secret)->lockForUpdate()->value('expires_at');
                    if (! is_string($deadline) || CarbonImmutable::now()->gte(CarbonImmutable::parse($deadline))) {
                        throw new InvalidArgumentException('Installation attempt expired.');
                    }

                    $this->writer->lockConfirmedScope($plan, $confirmationHash);
                    $this->readiness->assertReady($plan, $reconciliation);
                    $this->writer->createBoundIdentity($plan);
                    $setupId = $this->consumeForBoundOwner($plan);
                    $this->writer->installAuthority($plan, $setupId);
                    $this->writer->assertInstalledScope($plan);
                    $now = CarbonImmutable::now();
                    if ($secret->whereRaw('expires_at > clock_timestamp()')->update([
                        'state' => 'consumed', 'verifier_reference' => null,
                    ]) !== 1 || $control->update([
                        'state' => 'installed', 'installed_at' => $now, 'updated_at' => $now,
                    ]) !== 1) {
                        throw new InvalidArgumentException('Installation changed during commit.');
                    }

                    return new ExecutionOutcome('installed:'.$plan->secretId, [
                        'target' => $target, 'operator_reference' => $plan->operatorReference,
                        'secret_id' => $plan->secretId, 'generation' => $plan->generation,
                        'account' => $plan->accountSubject->value, 'setup_id' => $setupId,
                        'confirmation_fingerprint' => $confirmationHash, 'state' => 'installed',
                    ]);
                });
            },
            requestBinding: $binding,
            onCommittedReplay: function () use ($plan): void {
                $this->transactions->protectedInstallation(function () use ($plan): void {
                    if (! DB::table('installation_controls')->where('target_id', $plan->target->value)
                        ->where('generation', $plan->generation)->where('state', 'installed')->lockForUpdate()->first()
                        || ! DB::table('deployment_secrets')->where('id', $plan->secretId)
                            ->where('target_id', $plan->target->value)->where('generation', $plan->generation)
                            ->where('state', 'consumed')->exists()
                        || ! DB::table('installation_owner_setups')->where('secret_id', $plan->secretId)
                            ->where('fingerprint', $plan->inputFingerprint)->whereNotNull('consumed_at')->exists()) {
                        throw new InvalidArgumentException('Installation reconciliation required.');
                    }
                    $this->writer->assertInstalledScope($plan);
                });
            },
        );
        if ($result !== 'installed:'.$plan->secretId) {
            throw new InvalidArgumentException('Uncertain installation outcome.');
        }
    }

    /** Consume only inside the serialized installation transaction after the prospective user is bound. */
    private function consumeForBoundOwner(InstallationStagingPlan $plan): string
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Protected transaction required.');
        }
        $row = InstallationOwnerRecords::current($plan);
        InstallationOwnerRecords::requireProofs($row);
        $account = $plan->accountSubject->value;
        $owner = DB::table('protected_root_identity as root')
            ->join('main_portal_identity as portal', 'portal.id', '=', 'root.portal_id')
            ->join('main_account_bindings as binding', 'binding.portal_id', '=', 'root.portal_id')
            ->join('user_masters as u', 'u.id', '=', 'binding.user_id')
            ->where('portal.target_id', $plan->target->value)->where('root.account_id', $account)
            ->where('binding.user_id', $account)->where('u.email', $plan->email)
            ->where('u.state', 'Pending Verification')->lockForUpdate()->first(['u.user_code']);
        if (! is_string($owner->user_code ?? null) || preg_match('/^[A-Z]{2}[0-9]{4}$/D', $owner->user_code) !== 1
            || ! is_string($row->seed_ciphertext) || ! is_string($row->password_ciphertext)
            || $row->verified_step === null || DB::table('password_history')->where('user_id', $account)->exists()) {
            throw new InvalidArgumentException('Bound owner enrollment unavailable.');
        }
        $hash = Crypt::decryptString($row->password_ciphertext);
        if (password_get_info($hash)['algoName'] !== 'argon2id'
            || strlen(Crypt::decryptString($row->seed_ciphertext)) !== 20) {
            throw new InvalidArgumentException('Invalid protected enrollment.');
        }
        $changed = DB::table('credential_identities')->where('user_id', $account)->whereNull('password_hash')
            ->update(['password_hash' => $hash, 'established_at' => now(), 'generation' => DB::raw('generation + 1')]);
        if ($changed !== 1) {
            throw new InvalidArgumentException('Protected credential already established.');
        }
        DB::table('password_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'user_id' => $account, 'hash' => $hash, 'created_at' => now(),
        ]);
        DB::table('totp_authenticators')->insert([
            'user_id' => $account, 'encrypted_secret' => $row->seed_ciphertext,
            'last_step' => $row->verified_step, 'enrolled_at' => now(),
        ]);
        DB::table('totp_challenge_state')->insertOrIgnore(['user_id' => $account]);
        if (DB::table('user_masters')->where('id', $account)->where('state', 'Pending Verification')
            ->update(['email_verified' => true, 'state' => 'Active']) !== 1
            || DB::table('installation_owner_setups')->where('id', $row->id)->whereNull('closed_at')
                ->where('expires_at', '>', now())->update(InstallationOwnerRecords::erase() + ['consumed_at' => now()]) !== 1) {
            throw new InvalidArgumentException('Protected setup changed.');
        }

        return $row->id;
    }
}
