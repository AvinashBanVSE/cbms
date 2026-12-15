<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use InvalidArgumentException;
use SensitiveParameter;

/** Verifies fresh configuration factors through the canonical current-session ledger. */
final readonly class DatabaseConfigurationFreshProof
{
    public function __construct(private SessionLedger $sessions) {}

    public function verify(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] SessionAdministrationProof $proof,
    ): CanonicalIdentifier {
        return $this->attempt($actor, $session, $secret, $proof)
            ?? throw new InvalidArgumentException('Configuration proof unavailable.');
    }

    /** A failed challenge must return through the owning transaction before it is denied. */
    public function attempt(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, #[SensitiveParameter] SessionAdministrationProof $proof): ?CanonicalIdentifier
    {
        SecurityChangeFence::assertHeld();
        if (! $this->sessions->verifyCurrentFactors($actor->account, $session, $secret, $proof->password, $proof->mfaCode)) {
            return null;
        }

        return CanonicalIdentifier::generate();
    }
}
