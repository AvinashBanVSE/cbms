<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Transient authenticated evidence; never persisted with an approval request. */
final readonly class SessionAdministrationExecutionBinding
{
    public function __construct(
        public TrustedContext $actor,
        public CanonicalIdentifier $session,
        #[SensitiveParameter] public string $secret,
        public SessionAdministrationProof $freshProof,
        public CanonicalIdentifier $confirmation,
        public ?CanonicalIdentifier $preview,
    ) {}
}
