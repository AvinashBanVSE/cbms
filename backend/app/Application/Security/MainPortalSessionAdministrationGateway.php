<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use SensitiveParameter;

/** Protected Main Portal HTTP adapter for GF-04D Session administration. */
final readonly class MainPortalSessionAdministrationGateway implements MainPortalSessionAdministrationGatewayContract
{
    public function __construct(
        private AdministrativeSessionOperations $operations,
        private DataProtectionAccess $protection,
        private MainPortalInstallationAccess $installation,
    ) {}

    /** @param non-empty-list<CanonicalIdentifier> $selection */
    public function history(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $actorAccount,
        CanonicalIdentifier $currentSession,
        #[SensitiveParameter] string $sessionSecret,
        CanonicalIdentifier $account,
        array $selection,
    ): array {
        $portal = $this->installation->resolve($target, $ingress, $actorAccount);
        $binding = SecurityAccounts::binding($actorAccount->value);
        if ($binding['kind'] !== 'main' || $binding['business'] !== $portal) {
            throw new InvalidArgumentException('Main Portal account binding unavailable.');
        }

        $actor = TrustedContext::fromVerifiedFacts(
            $actorAccount,
            $actorAccount,
            'main',
            CanonicalIdentifier::fromString($portal),
            'security',
        );

        return $this->protection->sessionHistoryProjection($actor, $currentSession, $sessionSecret, $account, $selection);
    }

    /** @param non-empty-list<CanonicalIdentifier> $selection */
    public function view(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $actorAccount,
        CanonicalIdentifier $currentSession,
        #[SensitiveParameter] string $sessionSecret,
        CanonicalIdentifier $account,
        array $selection,
    ): array {
        $portal = $this->installation->resolve($target, $ingress, $actorAccount);
        $binding = SecurityAccounts::binding($actorAccount->value);
        if ($binding['kind'] !== 'main' || $binding['business'] !== $portal) {
            throw new InvalidArgumentException('Main Portal account binding unavailable.');
        }

        $actor = TrustedContext::fromVerifiedFacts(
            $actorAccount,
            $actorAccount,
            'main',
            CanonicalIdentifier::fromString($portal),
            'security',
        );

        return $this->protection->sessionProjection($actor, $currentSession, $sessionSecret, $account, $selection);
    }

    /** @param non-empty-list<SessionAdministrationTarget> $targets */
    public function revoke(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $actorAccount,
        CanonicalIdentifier $currentSession,
        #[SensitiveParameter] string $sessionSecret,
        CanonicalIdentifier $account,
        SessionAdministrationOperation $operation,
        array $targets,
        string $reason,
        string $requestKey,
        CanonicalIdentifier $confirmation,
        #[SensitiveParameter] SessionAdministrationProof $proof,
        ?CanonicalIdentifier $preview = null,
    ): SessionAdministrationResult {
        $portal = $this->installation->resolve($target, $ingress, $actorAccount);
        $binding = SecurityAccounts::binding($actorAccount->value);
        if ($binding['kind'] !== 'main' || $binding['business'] !== $portal) {
            throw new InvalidArgumentException('Main Portal account binding unavailable.');
        }

        $actor = TrustedContext::fromVerifiedFacts(
            $actorAccount,
            $actorAccount,
            'main',
            CanonicalIdentifier::fromString($portal),
            'security',
        );

        return $this->operations->revoke(
            $actor,
            $currentSession,
            $sessionSecret,
            new SessionAdministrationCommand(
                $operation,
                $account,
                $targets,
                $reason,
                $requestKey,
                $confirmation,
                $proof,
                $preview,
            ),
        );
    }
}
