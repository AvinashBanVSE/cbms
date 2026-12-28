<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\TrustedContext;
use App\Application\Security\MainPortalInstallationAccess;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Binds authenticated Main Portal administration to the existing configuration
 * writers. It does not bypass their authorization, fresh-proof or approval gates.
 */
final readonly class MainPortalConfigurationGateway implements MainPortalConfigurationGatewayContract
{
    public function __construct(
        private MainPortalInstallationAccess $installation,
        private SessionPolicyWriter $sessions,
        private SecurityPolicyWriter $security,
    ) {}

    public function writeSessionPolicy(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SessionPolicyChange $change,
        string $requestKey,
        #[SensitiveParameter] SessionAdministrationProof $proof,
        bool $controlledRetry = false,
    ): string {
        $owner = $this->owner($target, $ingress, $account);

        return $this->sessions->execute(
            $owner['actor'], $session, $secret,
            $owner['target'], $change, $requestKey, $proof, $controlledRetry,
        );
    }

    public function writeSecurityPolicy(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SecurityPolicyChange $change,
        string $requestKey,
        #[SensitiveParameter] SessionAdministrationProof $proof,
        bool $controlledRetry = false,
    ): string {
        $owner = $this->owner($target, $ingress, $account);

        return $this->security->execute(
            $owner['actor'], $session, $secret,
            $owner['target'], $change, $requestKey, $proof, $controlledRetry,
        );
    }

    /** @return array{actor:TrustedContext,target:RoleOwner} */
    private function owner(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
    ): array {
        $portal = $this->installation->resolve($target, $ingress, $account);
        $binding = SecurityAccounts::binding($account->value);
        if ($binding['kind'] !== 'main' || $binding['business'] !== $portal) {
            throw new InvalidArgumentException('Main Portal account binding unavailable.');
        }

        $portalId = CanonicalIdentifier::fromString($portal);

        return [
            'actor' => TrustedContext::fromVerifiedFacts($account, $account, 'main', $portalId, 'configuration'),
            'target' => new RoleOwner('main', $portalId),
        ];
    }
}
