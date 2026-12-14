<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;
use SensitiveParameter;

/** Fresh credential factors supplied only for this internal administrative operation. */
final readonly class SessionAdministrationProof
{
    public function __construct(
        #[SensitiveParameter] public string $password,
        #[SensitiveParameter] public ?string $mfaCode,
    ) {
        if ($password === '' || ($mfaCode !== null && preg_match('/^[0-9]{6}$/D', $mfaCode) !== 1)) {
            throw new InvalidArgumentException('Invalid session administration proof.');
        }
    }
}
