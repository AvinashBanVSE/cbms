<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Delegates installation-only sensitive context to an already-qualified edge. */
final readonly class RequestAttributeProtectedInstallationContext implements ProtectedInstallationContext
{
    public const ATTRIBUTE = 'cbms.protected_installation_context';

    public function __construct(private Request $request) {}

    public function operatorReference(): string
    {
        return $this->context()->operatorReference();
    }

    public function verifierKey(): string
    {
        return $this->context()->verifierKey();
    }

    private function context(): ProtectedInstallationContext
    {
        $ingress = $this->request->attributes->get(RequestAttributeTrustedIngressProvider::ATTRIBUTE);
        if (! $ingress instanceof CanonicalIngress || $ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Protected installation ingress unavailable.');
        }
        $context = $this->request->attributes->get(self::ATTRIBUTE);
        if (! $context instanceof ProtectedInstallationContext || $context === $this) {
            throw new InvalidArgumentException('Protected installation context unavailable.');
        }

        return $context;
    }
}
