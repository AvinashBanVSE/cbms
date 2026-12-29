<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Installation\InstallationOwnerChannel;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\RequestAttributeInstallationOwnerChannel;
use App\Application\Security\PasswordPolicy;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SensitiveParameter;

final class InstallationOwnerChannelTest extends TestCase
{
    public function test_adapter_delegates_only_after_trusted_platform_ingress(): void
    {
        $request = Request::create('/protected-owner');
        $request->attributes->set(
            RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
        );
        $channel = new class implements InstallationOwnerChannel
        {
            public bool $asserted = false;

            public bool $delivered = false;

            public ?string $deliveryReference = null;

            public function assertPrivateSession(InstallationStagingPlan $plan): void
            {
                $this->asserted = true;
            }

            public function policy(InstallationStagingPlan $plan): array
            {
                return ['sessionMinutes' => 10, 'temporaryPasswordMinutes' => 5,
                    'temporaryPasswordChannel' => 'email', 'otpChannel' => 'email',
                    'password' => new PasswordPolicy(minimum: 15, protectedOwner: true)];
            }

            public function deliver(InstallationStagingPlan $plan, string $setup, string $purpose,
                #[SensitiveParameter] string $value, string $deliveryReference): void
            {
                $this->delivered = true;
                $this->deliveryReference = $deliveryReference;
            }
        };
        $request->attributes->set(RequestAttributeInstallationOwnerChannel::ATTRIBUTE, $channel);
        $adapter = new RequestAttributeInstallationOwnerChannel($request);
        $plan = $this->plan();

        $adapter->assertPrivateSession($plan);
        self::assertTrue($channel->asserted);
        self::assertSame(10, $adapter->policy($plan)['sessionMinutes']);
        $adapter->deliver($plan, 'setup-id', 'installation.email', 'synthetic-code', 'delivery-01');
        self::assertTrue($channel->delivered);
        self::assertSame('delivery-01', $channel->deliveryReference);
    }

    public function test_adapter_rejects_missing_or_non_platform_ingress_before_delegation(): void
    {
        $request = Request::create('/protected-owner');
        $request->attributes->set(
            RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'organization', 4),
        );
        $channel = $this->createMock(InstallationOwnerChannel::class);
        $channel->expects(self::never())->method('assertPrivateSession');
        $request->attributes->set(RequestAttributeInstallationOwnerChannel::ATTRIBUTE, $channel);

        $this->expectException(InvalidArgumentException::class);
        (new RequestAttributeInstallationOwnerChannel($request))->assertPrivateSession($this->plan());
    }

    private function plan(): InstallationStagingPlan
    {
        return new InstallationStagingPlan(
            CanonicalIdentifier::generate(), 'secret-id', 2,
            'operator-1', CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorization', 'Legal', 'Private Limited', 'Trade', 'Association',
            [CanonicalIdentifier::generate()], CanonicalIdentifier::generate(), 'owner@example.test',
            'both_required', str_repeat('a', 64),
        );
    }
}
