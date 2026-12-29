<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Installation\InstallationOwnerChannel;
use App\Application\Installation\InstallationOwnerSetup;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Security\BreachChecker;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\PasswordPolicy;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\TotpAuthenticator;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Tests\TestCase;

final class InstallationOwnerSetupIntegrationTest extends TestCase
{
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
        self::assertSame('installation.session:'.$this->setupId(), $channel->deliveries[0]['reference']);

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

        $setup->begin($plan);
        $setup->resumeForOwnerChannel($plan);
        self::assertCount(2, $channel->deliveries);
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

    private function setupId(): string
    {
        $id = DB::table('installation_owner_setups')->value('id');
        self::assertIsString($id);

        return $id;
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
