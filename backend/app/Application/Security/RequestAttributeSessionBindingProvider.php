<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;

/**
 * Protected web-session adapter. The qualified edge supplies both the exact
 * ingress and its matching SessionBinding; absent or mismatched facts fail
 * closed instead of deriving a binding from request headers or account input.
 */
final class RequestAttributeSessionBindingProvider implements SessionBindingProvider
{
    public const ATTRIBUTE = 'cbms.session_binding';

    public function __construct(private readonly Request $request) {}

    public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
    {
        if ($kind !== 'main') {
            return null;
        }

        $binding = $this->request->attributes->get(self::ATTRIBUTE);
        $ingress = $this->request->attributes->get(RequestAttributeTrustedIngressProvider::ATTRIBUTE);
        if (! $binding instanceof SessionBinding || ! $ingress instanceof CanonicalIngress
            || $binding->client !== 'web' || $binding->ingress === null
            || $binding->ingress->host !== $ingress->host
            || $binding->ingress->kind !== $ingress->kind
            || $binding->ingress->generation !== $ingress->generation
            || $ingress->kind !== 'platform') {
            return null;
        }

        return $binding;
    }
}
