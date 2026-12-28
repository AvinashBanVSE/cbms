<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\CanonicalIngress;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/**
 * Protected Main Portal adapter for the existing administrative Session writer.
 * It derives the actor context from the installed Main Portal binding and adds
 * no authority beyond AdministrativeSessionOperations.
 */
interface MainPortalSessionAdministrationGatewayContract
{
    /**
     * @param  non-empty-list<CanonicalIdentifier>  $selection
     * @return list<array{id: string, session: string, operation: string, outcome: string,
     *     expected_generation: string, actual_generation: string, recorded_at: string}>
     */
    public function history(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $actorAccount,
        CanonicalIdentifier $currentSession,
        #[SensitiveParameter] string $sessionSecret,
        CanonicalIdentifier $account,
        array $selection,
    ): array;

    /**
     * @param  non-empty-list<CanonicalIdentifier>  $selection
     * @return list<array<string, string>>
     */
    public function view(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $actorAccount,
        CanonicalIdentifier $currentSession,
        #[SensitiveParameter] string $sessionSecret,
        CanonicalIdentifier $account,
        array $selection,
    ): array;

    /**
     * @param  non-empty-list<SessionAdministrationTarget>  $targets
     */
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
    ): SessionAdministrationResult;
}
