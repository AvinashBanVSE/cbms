<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;

/** Protected-console safe status projection; the qualified contract retains the authority boundary. */
final class ProtectedConsoleStatusController extends Controller
{
    public function __construct(private readonly MainPortalOperationalOverviewContract $overview) {}

    public function show(string $target): JsonResponse
    {
        return response()->json($this->overview->read(CanonicalIdentifier::fromString($target)));
    }
}
