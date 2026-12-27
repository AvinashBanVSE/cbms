<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Execution\TrustedIngressProvider;
use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Protected read-only Main Portal overview adapter; it cannot install or grant owner authority. */
final class MainPortalOverviewController extends Controller
{
    public function __construct(
        private readonly MainPortalOperationalOverviewContract $overview,
        private readonly TrustedIngressProvider $ingress,
    ) {}

    public function show(Request $request, string $target): JsonResponse
    {
        if ($this->ingress->resolve($request)->kind !== 'platform') {
            throw new InvalidArgumentException('Protected Main Portal ingress unavailable.');
        }

        return response()->json($this->overview->read(CanonicalIdentifier::fromString($target)));
    }
}
