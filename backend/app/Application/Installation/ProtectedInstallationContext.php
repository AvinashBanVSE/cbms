<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Sensitive, request-scoped material supplied by the qualified protected
 * console edge. The application never derives either value from client input.
 */
interface ProtectedInstallationContext
{
    public function operatorReference(): string;

    public function verifierKey(): string;
}
