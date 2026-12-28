<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Security\PasswordPolicy;
use Illuminate\Http\Request;
use InvalidArgumentException;
use SensitiveParameter;

/** Delegates prospective-owner setup only to a qualified private channel edge. */
final readonly class RequestAttributeInstallationOwnerChannel implements InstallationOwnerChannel
{
    public const ATTRIBUTE = 'cbms.installation_owner_channel';

    public function __construct(private Request $request) {}

    public function assertPrivateSession(InstallationStagingPlan $plan): void
    {
        $this->channel()->assertPrivateSession($plan);
    }

    public function policy(InstallationStagingPlan $plan): array
    {
        return $this->channel()->policy($plan);
    }

    public function deliver(
        InstallationStagingPlan $plan,
        string $setup,
        string $purpose,
        #[SensitiveParameter] string $value,
        ?string $deliveryReference = null,
    ): void {
        $this->channel()->deliver($plan, $setup, $purpose, $value, $deliveryReference);
    }

    private function channel(): InstallationOwnerChannel
    {
        $ingress = $this->request->attributes->get(RequestAttributeTrustedIngressProvider::ATTRIBUTE);
        if (! $ingress instanceof CanonicalIngress || $ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Protected owner channel ingress unavailable.');
        }
        $channel = $this->request->attributes->get(self::ATTRIBUTE);
        if (! $channel instanceof InstallationOwnerChannel || $channel === $this) {
            throw new InvalidArgumentException('Protected owner channel unavailable.');
        }

        return $channel;
    }
}
