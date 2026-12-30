<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Installation\InstallationOwnerChannel;
use App\Application\Installation\InstallationOwnerSetup;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\ProtectedInstallationOwnerSetupReadiness;
use App\Application\Security\BreachChecker;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\PasswordPolicy;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\TotpAuthenticator;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Tests\TestCase;

final class InstallationOwnerSetupIntegrationTest extends TestCase
{
    public function test_resume_requires_a_persisted_owner_setup_for_the_exact_plan(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        $this->expectExceptionMessage('Protected owner setup unavailable.');
        $setup->resumeForOwnerChannel($plan);
    }

    public function test_owner_channel_resume_delivers_a_pending_totp_seed_after_credential_establishment(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        $session = $setup->begin($plan);
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        $setup->sendOtp($plan, $session, 'installation.email');
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $channel->deliveries[2]['value']));
        $setup->establish($plan, $session, 'Owner-password-12345!');

        $setup->resumeForOwnerChannel($plan);

        self::assertSame([
            'installation.session', 'installation.temporary', 'installation.email', 'installation.totp',
        ], array_column($channel->deliveries, 'purpose'));
        self::assertSame('delivered', DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('totp_delivery_state'));
    }

    public function test_interrupted_email_otp_delivery_is_uncertain_and_requires_reconciliation(): void
    {
        $channel = $this->channel();
        $channel->failPurpose = 'installation.email';
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        $session = $setup->begin($plan);
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));

        try {
            $setup->sendOtp($plan, $session, 'installation.email');
            self::fail('An interrupted installation email delivery was reported as successful.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Installation OTP delivery outcome unavailable.', $exception->getMessage());
        }

        self::assertSame('uncertain', DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('email_otp_delivery_state'));
        $this->expectExceptionMessage('Installation OTP delivery reconciliation required.');
        $setup->sendOtp($plan, $session, 'installation.email');
    }

    public function test_begin_persists_and_delivers_a_private_setup_once_and_exposes_only_status(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        $session = $setup->begin($plan);

        self::assertCount(2, $channel->deliveries);
        self::assertSame(['installation.session', 'installation.temporary'], array_column($channel->deliveries, 'purpose'));
        self::assertNotSame('', $session);
        self::assertSame($session, $channel->deliveries[0]['value']);
        self::assertSame('installation.session:'.$this->setupId($plan), $channel->deliveries[0]['reference']);

        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->first();
        self::assertNotNull($row);
        self::assertSame('delivered', $row->session_delivery_state);
        self::assertSame('delivered', $row->temporary_delivery_state);
        self::assertNotNull($row->session_delivered_at);
        self::assertNotNull($row->temporary_delivered_at);
        self::assertNull($row->session_delivery_claimed_at);
        self::assertNull($row->temporary_delivery_claimed_at);
        self::assertNotSame($session, $row->session_ciphertext);

        $status = $setup->status($plan, $session);
        self::assertSame($plan->target, $status->target);
        self::assertSame($plan->generation, $status->generation);
        self::assertSame('temporary_password', $status->mode);
        self::assertFalse($status->emailVerified);
        self::assertFalse($status->temporaryVerified);
        self::assertFalse($status->otpVerified);
        self::assertFalse($status->passwordEstablished);
        self::assertFalse($status->totpEnrolled);
        self::assertArrayNotHasKey('session', get_object_vars($status));
        self::assertArrayNotHasKey('password', get_object_vars($status));
        self::assertArrayNotHasKey('totpSeed', get_object_vars($status));

        $setup->beginForOwnerChannel($plan);
        $setup->begin($plan);
        $setup->resumeForOwnerChannel($plan);
        self::assertCount(2, $channel->deliveries);
    }

    public function test_status_and_credential_establishment_reject_wrong_session_and_weak_password(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);

        try {
            $setup->status($plan, 'wrong-private-session');
            self::fail('A status request with the wrong private session was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected session unavailable.', $exception->getMessage());
        }

        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        $setup->sendOtp($plan, $session, 'installation.email');
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $channel->deliveries[2]['value']));

        try {
            $setup->establish($plan, $session, 'weak');
            self::fail('A weak protected-owner password was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Password does not meet effective policy.', $exception->getMessage());
        }
        self::assertNull(DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('password_established_at'));
    }

    public function test_active_otp_delivery_claim_is_not_dispatched_twice(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        $setup->sendOtp($plan, $session, 'installation.email');
        $deliveryCount = count($channel->deliveries);

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'email_otp_delivered_at' => null,
            'email_otp_delivery_state' => 'pending',
            'email_otp_delivery_claimed_at' => now(),
        ]);
        $setup->sendOtp($plan, $session, 'installation.email');

        self::assertCount($deliveryCount, $channel->deliveries);
        self::assertSame('pending', DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('email_otp_delivery_state'));
    }

    public function test_an_uncertain_delivery_is_fenced_until_its_outcome_is_reconciled(): void
    {
        $channel = $this->channel();
        $channel->failPurpose = 'installation.temporary';
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        try {
            $setup->begin($plan);
            self::fail('An uncertain private delivery was reported as successful.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected owner delivery outcome unavailable.', $exception->getMessage());
        }

        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertSame('delivered', $row->session_delivery_state);
        self::assertSame('uncertain', $row->temporary_delivery_state);
        self::assertNotNull($row->temporary_delivery_claimed_at);
        self::assertNull($row->temporary_delivered_at);
        self::assertCount(1, $channel->deliveries);

        try {
            $setup->resumeForOwnerChannel($plan);
            self::fail('An unresolved delivery was resumed without reconciliation.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected owner delivery reconciliation required.', $exception->getMessage());
        }

        self::assertSame('uncertain', DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('temporary_delivery_state'));
        self::assertCount(1, $channel->deliveries);
    }

    public function test_owner_proofs_gate_password_establishment_and_one_time_totp_delivery(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        $session = $setup->begin($plan);
        self::assertFalse($setup->prove($plan, $session, 'installation.temporary', 'wrong-temporary-value'));
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        $setup->sendOtp($plan, $session, 'installation.email');
        $emailCode = $channel->deliveries[2]['value'];
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $emailCode));

        $setup->establishForOwnerChannel($plan, $session, 'Owner-password-12345!');

        self::assertSame([
            'installation.session', 'installation.temporary', 'installation.email', 'installation.totp',
        ], array_column($channel->deliveries, 'purpose'));
        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertNotNull($row->password_established_at);
        self::assertNotNull($row->seed_verifier);
        self::assertSame('delivered', $row->totp_delivery_state);
        self::assertNotNull($row->totp_delivered_at);
        self::assertNotNull($row->totp_delivery_reference);
        self::assertNotSame($channel->deliveries[3]['value'], $row->seed_ciphertext);

        $setup->establishForOwnerChannel($plan, $session, 'Owner-password-12345!');
        self::assertCount(4, $channel->deliveries);
    }

    public function test_owner_setup_readiness_accepts_complete_persisted_credential_and_totp_evidence(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        $setup->sendOtp($plan, $session, 'installation.email');
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $channel->deliveries[2]['value']));
        $setup->establishForOwnerChannel($plan, $session, 'Owner-password-12345!');

        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertIsString($row->seed_ciphertext);
        $seed = Crypt::decryptString($row->seed_ciphertext);
        self::assertTrue($setup->enroll($plan, $session, $seed, $this->totpCode($seed)));

        (new ProtectedInstallationOwnerSetupReadiness)->assertReady($plan);
        self::assertNotNull(DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('totp_enrolled_at'));
    }

    public function test_owner_setup_readiness_rejects_an_incomplete_persisted_setup(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $setup->begin($plan);

        $this->expectExceptionMessage('Protected owner setup readiness is unavailable.');
        (new ProtectedInstallationOwnerSetupReadiness)->assertReady($plan);
    }

    public function test_expired_delivery_claim_can_resume_after_authoritative_non_delivery_reconciliation(): void
    {
        $channel = $this->channel();
        $channel->failPurpose = 'installation.temporary';
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);

        try {
            $setup->begin($plan);
            self::fail('An interrupted delivery was reported as successful.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected owner delivery outcome unavailable.', $exception->getMessage());
        }

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'temporary_delivery_state' => 'pending',
            'temporary_delivery_claimed_at' => now()->subMinutes(6),
        ]);
        $channel->failPurpose = null;
        $setup->resumeDelivery($plan, 'installation.temporary');

        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertSame('delivered', $row->temporary_delivery_state);
        self::assertNotNull($row->temporary_delivered_at);
        self::assertCount(2, $channel->deliveries);
    }

    public function test_resume_rejects_an_unknown_private_delivery_purpose(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $setup->begin($plan);

        $this->expectExceptionMessage('Protected owner delivery purpose unavailable.');
        $setup->resumeDelivery($plan, 'installation.unknown');
    }

    public function test_resume_rejects_missing_persisted_delivery_material(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $setup->begin($plan);

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'temporary_ciphertext' => null,
            'temporary_delivery_state' => 'pending',
            'temporary_delivery_claimed_at' => null,
            'temporary_delivered_at' => null,
        ]);

        $this->expectExceptionMessage('Protected owner delivery recovery unavailable.');
        $setup->resumeDelivery($plan, 'installation.temporary');
    }

    public function test_resume_rejects_a_delivered_state_without_delivery_timestamp(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $setup->begin($plan);

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'temporary_delivery_state' => 'delivered',
            'temporary_delivered_at' => null,
            'temporary_delivery_claimed_at' => null,
        ]);

        $this->expectExceptionMessage('Protected owner delivery recovery unavailable.');
        $setup->resumeDelivery($plan, 'installation.temporary');
    }

    public function test_resume_skips_temporary_password_delivery_for_delivered_otp_mode(): void
    {
        $channel = $this->channel();
        $plan = $this->plan('delivered_otp');
        $setup = $this->ownerSetup($channel);

        $setup->begin($plan);
        $setup->resumeDelivery($plan, 'installation.temporary');

        self::assertSame(['installation.session'], array_column($channel->deliveries, 'purpose'));
    }

    public function test_resume_skips_a_temporary_delivery_after_its_proof_is_verified(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));

        $setup->resumeDelivery($plan, 'installation.temporary');

        self::assertSame(2, count($channel->deliveries));
    }

    public function test_send_otp_rejects_partial_persisted_delivery_material(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        $setup->sendOtp($plan, $session, 'installation.email');

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'email_otp_ciphertext' => null,
            'email_otp_delivered_at' => null,
            'email_otp_delivery_state' => 'pending',
            'email_otp_delivery_claimed_at' => null,
        ]);

        $this->expectExceptionMessage('Installation OTP delivery recovery unavailable.');
        $setup->sendOtp($plan, $session, 'installation.email');
    }

    public function test_send_otp_rejects_a_claimed_delivery_without_a_claim_timestamp(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        $setup->sendOtp($plan, $session, 'installation.email');

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'email_otp_delivered_at' => null,
            'email_otp_delivery_state' => 'claimed',
            'email_otp_delivery_claimed_at' => null,
        ]);

        $this->expectExceptionMessage('Installation OTP delivery recovery unavailable.');
        $setup->sendOtp($plan, $session, 'installation.email');
    }

    public function test_totp_enrollment_consumes_the_bound_seed_and_rejects_reuse(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        $setup->sendOtp($plan, $session, 'installation.email');
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $channel->deliveries[2]['value']));
        $setup->establishForOwnerChannel($plan, $session, 'Owner-password-12345!');

        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertIsString($row->seed_ciphertext);
        $seed = Crypt::decryptString($row->seed_ciphertext);
        self::assertTrue($setup->enroll($plan, $session, $seed, $this->totpCode($seed)));
        self::assertFalse($setup->enroll($plan, $session, $seed, $this->totpCode($seed)));
        self::assertNotNull(DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('totp_enrolled_at'));
    }

    public function test_repeated_invalid_totp_enrollment_erases_protected_credential_material(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        self::assertTrue($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        $setup->sendOtp($plan, $session, 'installation.email');
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $channel->deliveries[2]['value']));
        $setup->establishForOwnerChannel($plan, $session, 'Owner-password-12345!');

        $row = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertIsString($row->seed_ciphertext);
        $seed = Crypt::decryptString($row->seed_ciphertext);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::assertFalse($setup->enroll($plan, $session, $seed, 'invalid-totp-code'));
        }

        $closed = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->firstOrFail();
        self::assertNotNull($closed->closed_at);
        self::assertNull($closed->seed_ciphertext);
        self::assertNull($closed->password_ciphertext);
    }

    public function test_delivered_otp_mode_omits_temporary_delivery_and_consumes_email_proof_once(): void
    {
        $channel = $this->channel();
        $plan = $this->plan('delivered_otp');
        $setup = $this->ownerSetup($channel);

        $session = $setup->begin($plan);

        self::assertCount(1, $channel->deliveries);
        $setup->sendOtp($plan, $session, 'installation.email');
        $code = $channel->deliveries[1]['value'];
        self::assertTrue($setup->prove($plan, $session, 'installation.email', $code));
        try {
            $setup->prove($plan, $session, 'installation.email', $code);
            self::fail('A verified installation email proof was reused.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Installation proof unavailable.', $exception->getMessage());
        }
        self::assertTrue($setup->status($plan, $session)->emailVerified);
    }

    public function test_expired_temporary_proof_is_rejected_without_consuming_setup_state(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'temporary_expires_at' => now()->subMinute(),
        ]);

        self::assertFalse($setup->prove($plan, $session, 'installation.temporary', $channel->deliveries[1]['value']));
        self::assertNull(DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('temporary_verified_at'));
    }

    public function test_invalid_email_otp_proof_is_rejected_without_erasing_the_bound_ciphertext(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $session = $setup->begin($plan);
        $setup->sendOtp($plan, $session, 'installation.email');
        $ciphertext = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('email_otp_ciphertext');

        self::assertFalse($setup->prove($plan, $session, 'installation.email', '000000'));
        self::assertSame($ciphertext, DB::table('installation_owner_setups')->where('target_id', $plan->target->value)
            ->value('email_otp_ciphertext'));
    }

    public function test_corrupted_persisted_session_and_delivery_material_fail_closed(): void
    {
        $channel = $this->channel();
        $plan = $this->plan();
        $setup = $this->ownerSetup($channel);
        $setup->begin($plan);

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'session_ciphertext' => 'corrupted-session-ciphertext',
        ]);
        try {
            $setup->begin($plan);
            self::fail('A corrupted persisted private session was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected owner delivery recovery unavailable.', $exception->getMessage());
        }

        DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->update([
            'temporary_ciphertext' => 'corrupted-delivery-ciphertext',
            'temporary_delivered_at' => null,
            'temporary_delivery_claimed_at' => null,
            'temporary_delivery_state' => 'pending',
        ]);
        try {
            $setup->resumeDelivery($plan, 'installation.temporary');
            self::fail('A corrupted persisted delivery value was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected owner delivery recovery unavailable.', $exception->getMessage());
        }
    }

    private function channel(): RecordingInstallationOwnerChannel
    {
        return new RecordingInstallationOwnerChannel;
    }

    private function ownerSetup(InstallationOwnerChannel $channel): InstallationOwnerSetup
    {
        $verifier = new SecretVerifier;
        $otp = new DeliveredOtp($verifier);
        $proofs = new RestrictedProofs($verifier, $otp);
        $totp = new TotpAuthenticator($proofs, $verifier);
        $breaches = new class implements BreachChecker
        {
            public function isBreached(#[SensitiveParameter] string $password): bool
            {
                return false;
            }
        };

        return new InstallationOwnerSetup($channel, $otp, $verifier, $totp, $breaches);
    }

    private function plan(string $mode = 'temporary_password'): InstallationStagingPlan
    {
        $target = CanonicalIdentifier::generate();
        $secret = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $draft = new InstallationStagingPlan(
            $target,
            $secret->value,
            2,
            'operator-1',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorization',
            'Legal',
            'Private Limited',
            'Trade',
            'Association',
            [CanonicalIdentifier::generate()],
            $account,
            'owner@example.test',
            $mode,
            str_repeat('0', 64),
        );
        $plan = new InstallationStagingPlan(
            $target,
            $secret->value,
            2,
            'operator-1',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorization',
            'Legal',
            'Private Limited',
            'Trade',
            'Association',
            $draft->owners,
            $account,
            'owner@example.test',
            $mode,
            $draft->computedFingerprint(),
        );
        $now = now();
        DB::table('installation_controls')->insert([
            'target_id' => $target->value,
            'state' => 'preparing',
            'generation' => $plan->generation,
            'operator_reference' => $plan->operatorReference,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('deployment_secrets')->insert([
            'id' => $secret->value,
            'target_id' => $target->value,
            'generation' => $plan->generation,
            'operator_reference' => $plan->operatorReference,
            'verifier_reference' => 'protected-reference',
            'state' => 'issued',
            'issued_at' => $now,
            'expires_at' => $now->copy()->addMinutes(10),
        ]);
        DB::table('execution_attempts')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'owner' => 'protected-installation',
            'operation' => 'installation.stage',
            'context_key' => $target->value,
            'request_key' => 'setup-test',
            'fingerprint' => $plan->inputFingerprint,
            'outcome_key' => 'staged:'.$secret->value.':'.$plan->generation,
            'status' => 'committed',
            'created_at' => $now,
            'completed_at' => $now,
        ]);

        return $plan;
    }

    private function setupId(InstallationStagingPlan $plan): string
    {
        $id = DB::table('installation_owner_setups')->where('target_id', $plan->target->value)->value('id');
        self::assertIsString($id);

        return $id;
    }

    private function totpCode(string $seed): string
    {
        $step = intdiv(now()->getTimestamp(), 30);
        $counter = pack('N2', intdiv($step, 4294967296), $step % 4294967296);
        $digest = hash_hmac('sha1', $counter, $seed, true);
        $offset = ord($digest[19]) & 15;
        $value = (((ord($digest[$offset]) & 127) << 24) | (ord($digest[$offset + 1]) << 16)
            | (ord($digest[$offset + 2]) << 8) | ord($digest[$offset + 3])) % 1000000;

        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }
}

final class RecordingInstallationOwnerChannel implements InstallationOwnerChannel
{
    /** @var list<array{purpose:string, value:string, reference:string}> */
    public array $deliveries = [];

    public ?string $failPurpose = null;

    public function assertPrivateSession(InstallationStagingPlan $plan): void {}

    public function policy(InstallationStagingPlan $plan): array
    {
        return [
            'sessionMinutes' => 10,
            'temporaryPasswordMinutes' => 5,
            'temporaryPasswordChannel' => 'email',
            'otpChannel' => 'email',
            'password' => new PasswordPolicy(minimum: 15, protectedOwner: true),
        ];
    }

    public function deliver(
        InstallationStagingPlan $plan,
        string $setup,
        string $purpose,
        #[SensitiveParameter] string $value,
        string $deliveryReference,
    ): void {
        if ($purpose === $this->failPurpose) {
            throw new InvalidArgumentException('Synthetic channel interruption.');
        }

        $this->deliveries[] = ['purpose' => $purpose, 'value' => $value, 'reference' => $deliveryReference];
    }
}
