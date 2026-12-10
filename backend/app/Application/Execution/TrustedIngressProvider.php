<?php

declare(strict_types=1);

namespace App\Application\Execution;

use Illuminate\Http\Request;

/** Adapter contract: verify trusted edge, TLS, exact active host and fenced registry generation. */
interface TrustedIngressProvider
{
    public function resolve(Request $request): CanonicalIngress;
}
