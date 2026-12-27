<?php

declare(strict_types=1);

namespace App\Application\Execution;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Protected adapter boundary: only a trusted edge adapter may place a verified
 * CanonicalIngress in the request attributes. Client headers are never parsed.
 */
final class RequestAttributeTrustedIngressProvider implements TrustedIngressProvider
{
    public const ATTRIBUTE = 'cbms.trusted_ingress';

    public function resolve(Request $request): CanonicalIngress
    {
        $ingress = $request->attributes->get(self::ATTRIBUTE);
        if (! $ingress instanceof CanonicalIngress) {
            throw new InvalidArgumentException('Trusted ingress unavailable.');
        }

        return $ingress;
    }
}
