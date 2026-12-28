<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Delegates only to an already-qualified console authority supplied by the protected edge. */
final readonly class RequestAttributeProtectedConsoleAuthority implements ProtectedConsoleAuthority
{
    public const ATTRIBUTE = 'cbms.protected_console_authority';

    public function __construct(private Request $request) {}

    public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
    {
        $ingress = $this->request->attributes->get(RequestAttributeTrustedIngressProvider::ATTRIBUTE);
        if (! $ingress instanceof CanonicalIngress || $ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Protected console ingress unavailable.');
        }
        $authority = $this->request->attributes->get(self::ATTRIBUTE);
        if (! $authority instanceof ProtectedConsoleAuthority || $authority === $this) {
            throw new InvalidArgumentException('Protected console authority unavailable.');
        }

        $authority->assertAuthorized($target, $purpose);
    }
}
